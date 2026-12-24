<?php
declare(strict_types=1);
namespace App\Repositories;

use App\Contracts\AdminUserRepository;
use App\Core\AdminUsersUnavailableException;
use App\Core\AdminUserInputException;
use App\Database\AdminUserGrantPlan;
use App\Database\GrantVerifier;
use App\Services\AuditLogger;
use PDO;

final class PdoAdminUserRepository implements AdminUserRepository
{
    private const FIELDS = 'id, username, email, display_name, is_active, auth_version, created_at, deleted_at, deleted_by';
    public readonly bool $driverCreationEnabled;

    public function __construct(private readonly PDO $db)
    {
        if ($db->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql' || $db->getAttribute(PDO::ATTR_ERRMODE) !== PDO::ERRMODE_EXCEPTION || $db->getAttribute(PDO::ATTR_EMULATE_PREPARES) !== false) {
            throw new AdminUsersUnavailableException();
        }
        $identity = $db->query('SELECT DATABASE() AS db_name, CURRENT_USER() AS account_name, @@GLOBAL.partial_revokes AS partial_revokes')->fetch(PDO::FETCH_ASSOC);
        if (($identity['db_name'] ?? null) !== \App\Database\RuntimeDatabase::name() || ($identity['account_name'] ?? null) !== 'up_van_auth_test@127.0.0.1') throw new AdminUsersUnavailableException();
        $resolved = GrantVerifier::currentUserGrants($db);
        $evaluation=\App\Database\BookingCapabilityGrantGuard::evaluate($resolved['grants'],AdminUserGrantPlan::deletionRules(),(bool)$identity['partial_revokes'],$resolved['roles_resolved'],true);
        if ($evaluation['status'] !== 'PASS') throw new AdminUsersUnavailableException();
        // The whole account already matched a reviewed union above.
        $driverGrant = GrantVerifier::evaluate($resolved['grants'], \App\Database\RuntimeDatabase::name(), AdminUserGrantPlan::driverCreationRules(), (bool)$identity['partial_revokes'], $resolved['roles_resolved']);
        $this->driverCreationEnabled = $driverGrant['missing_privileges'] === [];
    }

    private function roles(int $id): array
    {
        $q = $this->db->prepare('SELECT r.name FROM user_roles ur INNER JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=:id ORDER BY r.name');
        $q->execute(['id'=>$id]);
        return $q->fetchAll(PDO::FETCH_COLUMN);
    }

    public function listUsers(string $search, string $role, int $page): array
    {
        $conditions = ['u.deleted_at IS NULL']; $params = [];
        if ($search !== '') {
            $conditions[] = "(u.username LIKE :username ESCAPE '!' OR u.email LIKE :email ESCAPE '!' OR u.display_name LIKE :display_name ESCAPE '!')";
            $pattern = '%'.strtr($search, ['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $params = ['username'=>$pattern,'email'=>$pattern,'display_name'=>$pattern];
        }
        if ($role !== '') {
            $conditions[] = 'EXISTS (SELECT 1 FROM user_roles ur INNER JOIN roles r ON r.id=ur.role_id WHERE ur.user_id=u.id AND r.name=:role)';
            $params['role']=$role;
        }
        $q = $this->db->prepare('SELECT '.implode(', ',array_map(static fn(string $s): string=>'u.'.$s, explode(', ',self::FIELDS))).' FROM users u'.($conditions ? ' WHERE '.implode(' AND ',$conditions) : '').' ORDER BY u.id LIMIT :limit OFFSET :offset');
        foreach ($params as $key=>$value) $q->bindValue(':'.$key,$value,PDO::PARAM_STR);
        $q->bindValue(':limit',51,PDO::PARAM_INT); $q->bindValue(':offset',($page-1)*50,PDO::PARAM_INT); $q->execute();
        $rows=$q->fetchAll(PDO::FETCH_ASSOC); $hasNext=count($rows)>50; $rows=array_slice($rows,0,50);
        foreach ($rows as &$row) $row['roles']=$this->roles((int)$row['id']);
        return ['rows'=>$rows,'has_next'=>$hasNext,'page'=>$page];
    }

    public function findUser(int $id): ?array
    {
        $q=$this->db->prepare('SELECT '.self::FIELDS.' FROM users WHERE id=:id'); $q->execute(['id'=>$id]);
        $row=$q->fetch(PDO::FETCH_ASSOC);
        if (!is_array($row)) return null;
        $row['roles']=$this->roles($id); return $row;
    }

    public function transaction(callable $operation): mixed
    {
        if ($this->db->inTransaction()) throw new \RuntimeException('Nested account transaction rejected.');
        $q=$this->db->prepare('SELECT GET_LOCK(:name, :seconds)');
        $q->execute(['name'=>(\App\Database\RuntimeDatabase::name().':first_admin_provision'),'seconds'=>5]);
        if ((int)$q->fetchColumn()!==1) throw new AdminUsersUnavailableException();
        try {
            // Work checks must see a booking committed while we waited for its owner or driver lock.
            $this->db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');
            $this->db->beginTransaction(); $result=$operation(); $this->db->commit(); return $result;
        } catch (\Throwable $error) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $error;
        } finally {
            try { $q=$this->db->prepare('SELECT RELEASE_LOCK(:name)'); $q->execute(['name'=>(\App\Database\RuntimeDatabase::name().':first_admin_provision')]); }
            catch (\Throwable) { /* Connection closure releases the advisory lock. */ }
        }
    }

    public function lockUsers(array $ids): void
    {
        $ids=array_values(array_unique($ids)); sort($ids,SORT_NUMERIC);
        $q=$this->db->prepare('SELECT id FROM users WHERE id IN ('.implode(',',array_fill(0,count($ids),'?')).') ORDER BY id FOR UPDATE');
        $q->execute($ids); $q->fetchAll(PDO::FETCH_COLUMN);
    }

    public function activeAdminCount(): int
    {
        $q=$this->db->prepare("SELECT COUNT(DISTINCT u.id) FROM users u INNER JOIN user_roles ur ON ur.user_id=u.id INNER JOIN roles r ON r.id=ur.role_id WHERE u.is_active=1 AND u.deleted_at IS NULL AND r.name='admin'");
        $q->execute(); return (int)$q->fetchColumn();
    }

    public function nonDeletedAdminCount(): int
    {
        $q=$this->db->prepare("SELECT COUNT(DISTINCT u.id) FROM users u INNER JOIN user_roles ur ON ur.user_id=u.id INNER JOIN roles r ON r.id=ur.role_id WHERE u.deleted_at IS NULL AND r.name='admin'");
        $q->execute(); return (int)$q->fetchColumn();
    }

    public function lockDriverProfilesForUser(int $userId): void
    {
        if (!$this->db->inTransaction()) throw new \RuntimeException('Driver account rows must be locked inside the account transaction.');
        $q=$this->db->prepare('SELECT id FROM drivers WHERE user_id=:user_id ORDER BY id FOR UPDATE');
        $q->execute(['user_id'=>$userId]); $q->fetchAll(PDO::FETCH_COLUMN);
    }

    public function hasUnfinishedWork(int $userId): bool
    {
        if (!$this->db->inTransaction()) throw new \RuntimeException('Work checks must run inside the account transaction.');
        // Account and driver rows are already locked. Read the latest work without locking unrelated bookings.
        $checks=[
            ["SELECT id FROM booking_requests WHERE requester_id=:user_id AND deleted_at IS NULL AND workflow_status NOT IN ('completed','closed_rejected','cancelled') LIMIT 1",['user_id'=>$userId]],
            ["SELECT a.id FROM drivers d INNER JOIN vehicle_assignments a ON a.driver_id=d.id WHERE d.user_id=:user_id AND a.status='active' LIMIT 1",['user_id'=>$userId]],
            ["SELECT id FROM booking_requests WHERE deleted_at IS NULL AND workflow_status IN ('submitted','under_review','pending_approval','awaiting_assignment','assigned') AND JSON_UNQUOTE(JSON_EXTRACT(a4_request_data,'$.driver_selection.user_id'))=:user_id LIMIT 1",['user_id'=>(string)$userId]],
        ];
        foreach($checks as [$sql,$params]){
            $q=$this->db->prepare($sql);$q->execute($params);
            if($q->fetchColumn()!==false)return true;
        }
        return false;
    }

    public function createUser(string $username, ?string $email, string $displayName, string $hash, ?string $nickname = null): int
    {
        $params = ['username'=>$username,'email'=>$email,'display_name'=>$displayName,'hash'=>$hash];
        if ($nickname === null) {
            $q=$this->db->prepare('INSERT INTO users (username,email,display_name,password_hash,is_active) VALUES (:username,:email,:display_name,:hash,1)');
        } else {
            if (!$this->driverCreationEnabled) throw new AdminUsersUnavailableException();
            $params['nickname'] = $nickname;
            $q=$this->db->prepare('INSERT INTO users (username,email,display_name,password_hash,is_active,nickname) VALUES (:username,:email,:display_name,:hash,1,:nickname)');
        }
        $q->execute($params);
        return (int)$this->db->lastInsertId();
    }

    public function setDisplayName(int $id,string $expected,string $displayName): void
    {
        if ($id<1 || $displayName==='' || $this->db->inTransaction()===false) throw new AdminUserInputException('PROFILE_NAME_UPDATE_INVALID');
        $q=$this->db->prepare('UPDATE users SET display_name=:display_name WHERE id=:id AND display_name=:expected');
        $q->execute(['display_name'=>$displayName,'id'=>$id,'expected'=>$expected]);
        if ($q->rowCount()!==1) throw new AdminUserInputException('PROFILE_NAME_CONFLICT');
    }

    public function createOrLinkDriverProfile(int $userId, string $staffCode, string $displayName, ?string $contactPhone, int $actorUserId): int
    {
        if (!$this->driverCreationEnabled || !$this->db->inTransaction()) throw new AdminUsersUnavailableException();
        $lookup=$this->db->prepare('SELECT id,user_id,is_active FROM drivers WHERE staff_code=:staff_code FOR UPDATE');
        $lookup->execute(['staff_code'=>$staffCode]);
        $existing=$lookup->fetch(PDO::FETCH_ASSOC);
        if (is_array($existing)) {
            if ($existing['user_id']!==null || !(bool)$existing['is_active']) throw new AdminUserInputException('รหัสพนักงานขับรถนี้ไม่พร้อมเชื่อมบัญชี');
            $update=$this->db->prepare('UPDATE drivers SET user_id=:user_id WHERE id=:driver_id AND user_id IS NULL AND is_active=1');
            $update->execute(['user_id'=>$userId,'driver_id'=>(int)$existing['id']]);
            if ($update->rowCount()!==1) throw new AdminUserInputException('รหัสพนักงานขับรถนี้ถูกเชื่อมบัญชีแล้ว');
            return (int)$existing['id'];
        }
        $q=$this->db->prepare('INSERT INTO drivers (staff_code,display_name,contact_phone,is_active,user_id,created_by,updated_by) VALUES (:staff_code,:display_name,:contact_phone,1,:user_id,:created_by,:updated_by)');
        $q->execute(['staff_code'=>$staffCode,'display_name'=>$displayName,'contact_phone'=>$contactPhone,'user_id'=>$userId,'created_by'=>$actorUserId,'updated_by'=>$actorUserId]);
        $id=(int)$this->db->lastInsertId();
        if ($id<1) throw new \RuntimeException('Driver profile identity was not created.');
        return $id;
    }

    public function setRoles(int $id, array $roles): void
    {
        $q=$this->db->prepare('DELETE FROM user_roles WHERE user_id=:id'); $q->execute(['id'=>$id]);
        foreach ($roles as $role) {
            $q=$this->db->prepare('INSERT INTO user_roles (user_id,role_id) SELECT :id,id FROM roles WHERE name=:role');
            $q->execute(['id'=>$id,'role'=>$role]);
            if ($q->rowCount()!==1) throw new \RuntimeException('Role reference is unavailable.');
        }
    }

    public function setStatus(int $id, bool $active): void
    {
        $q=$this->db->prepare('UPDATE users SET is_active=:active WHERE id=:id'); $q->execute(['active'=>(int)$active,'id'=>$id]);
    }

    public function bumpAuthVersion(int $id): void
    {
        $q=$this->db->prepare('UPDATE users SET auth_version=auth_version+1 WHERE id=:id'); $q->execute(['id'=>$id]);
        if ($q->rowCount()!==1) throw new \RuntimeException('Account version update failed.');
    }
    public function setPasswordHash(int $id, string $hash): void
    {
        $q=$this->db->prepare('UPDATE users SET password_hash=:hash WHERE id=:id');
        $q->execute(['hash'=>$hash,'id'=>$id]);
        if ($q->rowCount()!==1) throw new \RuntimeException('Account password update failed.');
    }

    public function softDeleteUser(int $id, int $actorUserId, int $expectedAuthVersion): void
    {
        if (!$this->db->inTransaction()) throw new \RuntimeException('Account soft delete must run inside the account transaction.');
        $q=$this->db->prepare('UPDATE users SET deleted_at=UTC_TIMESTAMP(6), deleted_by=:actor, is_active=0, auth_version=auth_version+1 WHERE id=:id AND auth_version=:version AND deleted_at IS NULL');
        $q->execute(['actor'=>$actorUserId,'id'=>$id,'version'=>$expectedAuthVersion]);
        if ($q->rowCount()!==1) throw new AdminUserInputException('ข้อมูลบัญชีเปลี่ยนไปแล้ว กรุณาโหลดหน้าใหม่');
        $driver=$this->db->prepare('UPDATE drivers SET is_active=0 WHERE user_id=:id');
        $driver->execute(['id'=>$id]);
    }

    public function audit(int $actor, string $action, int $target, array $metadata): void
    {
        (new AuditLogger($this->db))->record($actor,$action,'user',(string)$target,$metadata);
    }
}
