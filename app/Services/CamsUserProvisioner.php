<?php
declare(strict_types=1);
namespace App\Services;

use App\Models\AuthState;
use App\Repositories\PdoAdminUserRepository;
use PDO;

/**
 * CAMS-only sign-in: find the local account by the verified email, create it on first sign-in,
 * and make its roles equal to what the CAMS level grants. Accounts an admin has disabled or
 * soft-deleted locally stay blocked.
 */
final class CamsUserProvisioner
{
    public function __construct(private readonly PDO $db,private readonly PdoAdminUserRepository $users) {}

    public static function create(): self
    {
        if (!\App\Core\AuthFeature::testExecutionEnabled()) throw new \App\Core\AdminUsersUnavailableException();
        $db=\App\Database\ConnectionFactory::connect('auth_test');
        return new self($db,new PdoAdminUserRepository($db));
    }

    /** @return AuthState|null null when the local account is disabled or deleted */
    public function resolve(string $email,?string $microsoftName,CamsAuthorization $cams): ?AuthState
    {
        $email=strtolower(trim($email));
        $roles=$cams->roles; sort($roles);
        return $this->users->transaction(function()use($email,$microsoftName,$cams,$roles):?AuthState{
            $q=$this->db->prepare('SELECT id FROM users WHERE email=:email FOR UPDATE');
            $q->execute(['email'=>$email]);
            $id=$q->fetchColumn();
            $created=false;
            if ($id===false) {
                $ins=$this->db->prepare('INSERT INTO users (username,email,display_name,password_hash,is_active) VALUES (:username,:email,:display_name,NULL,1)');
                $ins->execute(['username'=>$this->freeUsername($email),'email'=>$email,'display_name'=>self::displayName($microsoftName,$cams->displayName,$email)]);
                $id=(int)$this->db->lastInsertId();
                $created=true;
            }
            $id=(int)$id;
            $user=$this->users->findUser($id);
            if ($user===null||!$user['is_active']||$user['deleted_at']!==null) return null;
            // Driver accounts are managed locally (password sign-in); CAMS must never rewrite them.
            if (in_array('driver',$user['roles'],true)) throw new CamsDriverAccountException();
            $current=$user['roles']; sort($current);
            if ($current!==$roles) {
                $this->users->setRoles($id,$roles);
                if (!$created) $this->users->bumpAuthVersion($id);
                $this->users->audit($id,$created?'auth.cams.account_created':'auth.cams.roles_synced',$id,
                    ['source'=>'cams','level_code'=>$cams->levelCode,'roles'=>$roles,'previous_roles'=>$current]);
                $user=$this->users->findUser($id);
                if ($user===null) return null;
            }
            return new AuthState($id,true,(int)$user['auth_version'],$roles,(string)$user['display_name']);
        });
    }

    private function freeUsername(string $email): ?string
    {
        $local=substr($email,0,(int)strpos($email,'@'));
        if (!preg_match('/\A[A-Za-z0-9_.-]{3,50}\z/D',$local)) return null;
        $q=$this->db->prepare('SELECT 1 FROM users WHERE username=:username');
        $q->execute(['username'=>$local]);
        return $q->fetchColumn()===false?$local:null;
    }

    private static function displayName(?string $microsoftName,?string $camsName,string $email): string
    {
        foreach ([$microsoftName,$camsName] as $name) {
            $name=is_string($name)?trim($name):'';
            if ($name!==''&&mb_strlen($name)<=150&&preg_match('/[\x00-\x1F\x7F]/u',$name)===0) return $name;
        }
        return substr($email,0,(int)strpos($email,'@'));
    }
}
