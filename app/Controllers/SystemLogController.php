<?php
declare(strict_types=1);
namespace App\Controllers;
use App\Core\AuthorizationException;
use App\Core\SystemLogUnavailableException;
use App\Core\View;
use App\Models\AuthenticatedPrincipal;
use App\Models\SystemLogFilter;
use App\Services\AuthorizationPolicy;
use App\Services\SystemLogFactory;
use App\Services\SystemLogService;
final class SystemLogController
{
    public function __construct(private ?SystemLogService $service=null) {}
    public function index(?AuthenticatedPrincipal $actor): void
    {
        if ($actor===null) throw new AuthorizationException();
        $panel=$this->panelData($actor);
        if ($panel['status_code']!==200) http_response_code($panel['status_code']);
        View::renderWithWorkspaceLayout('admin/system-logs',['pageTitle'=>'System Log','activeNav'=>'system-logs','workspaceAuthenticated'=>true,'workspaceRoles'=>$actor->roles,'workspaceDisplayName'=>$actor->displayName]+$panel);
    }

    /** Read-only permission-checked listing for the dedicated System Log page. */
    public function panelData(AuthenticatedPrincipal $actor): array
    {
        if (!(new AuthorizationPolicy())->allows($actor->roles,'logs.view')) throw new AuthorizationException();
        $error=null; $listing=['rows'=>[],'has_next'=>false];
        $statusCode=200;
        try {
            $filter=new SystemLogFilter($_GET);
            $this->service ??= SystemLogFactory::create();
            $listing=$this->service->listing($actor,$filter);
        } catch (\InvalidArgumentException) {
            $statusCode=422; $error='ตัวกรองไม่ถูกต้อง กรุณาตรวจประเภทเหตุการณ์ รหัสผู้ดำเนินการ วันที่ และเลขหน้า'; $filter=new SystemLogFilter([]);
        } catch (SystemLogUnavailableException) {
            $statusCode=503; $error='System Log ยังไม่พร้อม ต้องตรวจสิทธิ์อ่าน audit_logs ของบัญชีทดสอบก่อน';
        }
        return ['filter'=>$filter,'rows'=>$listing['rows'],'hasNext'=>$listing['has_next'],'error'=>$error,'status_code'=>$statusCode];
    }

    /** Temporary Admin-only fixed-query migration readiness check; metadata queries are read-only. */
    public function migrationReadiness(?AuthenticatedPrincipal $actor): void
    {
        if ($actor===null || !(new AuthorizationPolicy())->allows($actor->roles,'logs.view')) throw new AuthorizationException();
        $result=null;
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET')==='POST') {
            if (!\App\Core\Csrf::valid($_POST['_token'] ?? null)) {
                http_response_code(419);
                $result=['error'=>'REQUEST_BLOCKED'];
            } else {
                $appEnvironment = strtolower(trim(\App\Core\Env::get('APP_ENV', 'production')));
                $runtimeIdentity = ['environment' => $appEnvironment === 'production'];
                $bookingIdentity = ['environment' => in_array($appEnvironment, ['local', 'development', 'test'], true)];

                try {
                    $pdo=\App\Core\Database::connect($runtimeIdentity);
                } catch (\App\Database\SafetyException|\PDOException $error) {
                    // Runtime guard remains authoritative; expose only a fixed diagnostic category.
                    $pdo=null;
                    $result=['error'=>'DATABASE_ACCESS_BLOCKED','error_code'=>self::migrationReadinessFailureCode($error)];
                }
                if ($pdo instanceof \PDO) {
                    $attempt=static function (callable $operation): array {
                        try { return ['ok'=>true,'value'=>$operation(),'code'=>null]; }
                        catch (\PDOException|\App\Database\SafetyException $error) { return ['ok'=>false,'value'=>null,'code'=>self::migrationReadinessFailureCode($error)]; }
                    };
                    $probeTable=static function (\PDO $pdo,string $name) use ($attempt): array {
                        return $attempt(static function () use ($pdo,$name): bool {
                            $q=$pdo->prepare('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=:table_name');
                            $q->execute(['table_name'=>$name]);
                            return (int)$q->fetchColumn()>0;
                        });
                    };
                    $ledgerTable=$probeTable($pdo,'schema_migrations');
                    $outboxTable=$probeTable($pdo,'notification_outbox');
                    $ledgerRead=['ok'=>false,'value'=>null];
                    if ($ledgerTable['ok'] && $ledgerTable['value']===true) {
                        $ledgerRead=$attempt(static fn()=> $pdo->query('SELECT version,checksum,status,completed_statements,total_statements FROM schema_migrations ORDER BY version DESC LIMIT 251')->fetchAll(\PDO::FETCH_ASSOC));
                    }
                    $grantRead=$attempt(static fn()=> $pdo->query('SHOW GRANTS')->fetchAll(\PDO::FETCH_COLUMN));
                    $ledgerRows=$ledgerRead['ok'] && is_array($ledgerRead['value']) ? $ledgerRead['value'] : [];
                    $ledgerTruncated=count($ledgerRows)>250;
                    if ($ledgerTruncated) $ledgerRows=array_slice($ledgerRows,0,250);
                    $ledgerError=(!$ledgerTable['ok'] || ($ledgerTable['value']===true && !$ledgerRead['ok'])) ? 'BLOCKED' : null;
                    $grantValues=$grantRead['ok'] && is_array($grantRead['value']) ? $grantRead['value'] : [];
                    $grantText=implode("\n",array_map('strval',$grantValues));
                    $all=$grantRead['ok'] && str_contains(strtoupper($grantText),'ALL PRIVILEGES');
                    $privileges=[];
                    foreach (['CREATE','SELECT','INSERT','UPDATE'] as $privilege) {
                        $privileges[$privilege]=$grantRead['ok'] ? ($all || preg_match('/\\b'.preg_quote($privilege,'/').'\\b/i',$grantText)===1) : null;
                    }
                    $latest=$ledgerRows[0] ?? null;
                    $identityPlan=\App\Database\MigrationPlan::MICROSOFT011;
                    $identityRow=null; $has012=false;
                    foreach ($ledgerRows as $row) {
                        if (($row['version'] ?? null)===$identityPlan['version']) $identityRow=$row;
                        if (preg_match('/^012(?:_|$)/',(string)($row['version'] ?? ''))===1) $has012=true;
                    }
                    $identityMatches=is_array($identityRow) && hash_equals((string)$identityPlan['sha256'],(string)($identityRow['checksum'] ?? '')) && ($identityRow['status'] ?? null)==='applied';
                    $checksAvailable=$ledgerTable['ok'] && $outboxTable['ok'] && $grantRead['ok'] && ($ledgerTable['value']===false || $ledgerRead['ok']);
                    $ready=$checksAvailable && $ledgerTable['value']===true && !$ledgerTruncated && is_array($latest) && ($latest['version'] ?? null)===$identityPlan['version'] && $identityMatches && !$has012 && $outboxTable['value']===false;
                    $result=[
                        'ledger_exists'=>$ledgerTable['ok'] ? (bool)$ledgerTable['value'] : null,
                        'ledger_error'=>$ledgerError,
                        'ledger_error_code'=>!$ledgerTable['ok'] ? ($ledgerTable['code'] ?? 'RUNTIME_POLICY') : ((!$ledgerRead['ok'] && $ledgerTable['value']===true) ? ($ledgerRead['code'] ?? 'RUNTIME_POLICY') : null),
                        'ledger_rows'=>$ledgerRows,
                        'ledger_truncated'=>$ledgerTruncated,
                        'latest'=>$latest,
                        'outbox_exists'=>$outboxTable['ok'] ? (bool)$outboxTable['value'] : null,
                        'outbox_error_code'=>$outboxTable['ok'] ? null : ($outboxTable['code'] ?? 'RUNTIME_POLICY'),
                        'runtime_privileges'=>$privileges,
                        'runtime_privileges_status'=>$grantRead['ok'] ? 'OK' : 'BLOCKED',
                        'grants_error_code'=>$grantRead['ok'] ? null : ($grantRead['code'] ?? 'RUNTIME_POLICY'),
                        'migration_012_candidate'=>$ready,
                        'migration_012_status'=>!$checksAvailable ? 'BLOCKED' : ($ready ? 'READY' : 'NOT_READY'),
                    ];
                }

                $bookingIdentity['submission_gate'] = \App\Core\BookingRuntimeFeature::submissionEnabled();
                if ($bookingIdentity['submission_gate']) {
                    try {
                        // Compare the booking connection independently. Never substitute it for the migration connection.
                        \App\Database\ConnectionFactory::connect('auth_test', true, $bookingIdentity);
                    } catch (\App\Database\SafetyException|\PDOException) {
                        // Unobserved checks stay UNKNOWN. No booking repository or write path is invoked.
                    }
                }

                $result['runtime_identity'] = $runtimeIdentity;
                $result['booking_identity'] = $bookingIdentity;
            }
        }
        \App\Core\View::renderWithWorkspaceLayout('admin/migration-readiness-diagnostic',['pageTitle'=>'ตรวจความพร้อม Migration','activeNav'=>'system-logs','workspaceAuthenticated'=>true,'workspaceRoles'=>$actor->roles,'workspaceDisplayName'=>$actor->displayName,'csrfToken'=>\App\Core\Csrf::token(),'result'=>$result]);
    }

    /** Map internal failures to fixed safe categories; raw driver messages never reach the view. */
    private static function migrationReadinessFailureCode(\Throwable $error): string
    {
        if ($error instanceof \App\Database\GrantGuardException) return 'DATABASE_GRANTS';
        if ($error instanceof \App\Database\SafeDatabaseException) return $error->duringConnect ? 'DATABASE_ENVIRONMENT' : 'RUNTIME_POLICY';
        if ($error instanceof \PDOException) {
            $state=(string)$error->getCode();
            if (isset($error->errorInfo[0]) && is_string($error->errorInfo[0])) $state=$error->errorInfo[0];
            return in_array($state,['42000','42501'],true) ? 'DATABASE_GRANTS' : 'RUNTIME_POLICY';
        }
        if ($error instanceof \App\Database\SafetyException) {
            $message=$error->getMessage();
            if (in_array($message,['Connected database target mismatch.','Authenticated MySQL account does not match connection purpose.','Database target rejected.','MySQL account does not match connection purpose.','MySQL account host must match 127.0.0.1.','Invalid database port.'],true)) return 'DATABASE_IDENTITY';
            if (str_contains(strtolower($message),'config') || str_contains(strtolower($message),'required')) return 'DATABASE_ENVIRONMENT';
        }
        return 'RUNTIME_POLICY';
    }
}
