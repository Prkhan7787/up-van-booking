<?php
declare(strict_types=1);
require dirname(__DIR__).'/bootstrap/cli.php';
require dirname(__DIR__).'/app/helpers.php';

use App\Controllers\FormPreviewController;
use App\Core\AuthorizationException;
use App\Core\BookingRuntimeFeature;
use App\Core\Csrf;
use App\Models\AuthenticatedPrincipal;
use App\Services\AuthorizationPolicy;

$checks=0;
function draftCheck(bool $condition,string $name):void
{
    global $checks;
    if(!$condition)throw new RuntimeException('FAIL: '.$name);
    $checks++;
}
final class MemorySessionHandler implements SessionHandlerInterface
{
    public function open(string $path,string $name):bool{return true;}
    public function close():bool{return true;}
    public function read(string $id):string|false{return '';}
    public function write(string $id,string $data):bool{return true;}
    public function destroy(string $id):bool{return true;}
    public function gc(int $max_lifetime):int|false{return 0;}
}

session_set_save_handler(new MemorySessionHandler(),true);
session_id('draftclear'.bin2hex(random_bytes(8)));
session_start();
$_SESSION['request_form_draft']=[
    11=>['fields'=>['purpose'=>'temporary'],'vehicle_id'=>'14','version'=>2],
    12=>['fields'=>['purpose'=>'other-user'],'vehicle_id'=>'15','version'=>1],
];
$_SESSION['csrf_token']=bin2hex(random_bytes(32));
$_POST=['_token'=>Csrf::token()];
$requester=new AuthenticatedPrincipal(11,1,['requester']);
$officer=new AuthenticatedPrincipal(12,1,['vehicle_officer']);
draftCheck((new AuthorizationPolicy())->allows($requester->roles,'booking.draft.clear_own'),'requester has session draft clear permission');
draftCheck(!(new AuthorizationPolicy())->allows($officer->roles,'booking.draft.clear_own'),'officer is denied requester draft clear permission');
ob_start();(new FormPreviewController())->clearSessionDraft($requester);$body=ob_get_clean();
draftCheck(json_decode($body,true)['status']==='cleared','session clear returns success response');
draftCheck(!isset($_SESSION['request_form_draft'][11])&&isset($_SESSION['request_form_draft'][12]),'clear affects only the authenticated user session key');

$_SESSION['request_form_draft'][11]=['fields'=>['purpose'=>'keep'],'vehicle_id'=>'14','version'=>3];
$_POST=['_token'=>'invalid'];http_response_code(200);
ob_start();(new FormPreviewController())->clearSessionDraft($requester);$body=ob_get_clean();
draftCheck(http_response_code()===419&&json_decode($body,true)['code']==='CSRF_INVALID','invalid CSRF is rejected');
draftCheck(isset($_SESSION['request_form_draft'][11]),'invalid CSRF leaves draft unchanged');

$_POST=['_token'=>Csrf::token()];http_response_code(200);
ob_start();(new FormPreviewController())->clearSessionDraft($officer);$body=ob_get_clean();
draftCheck(http_response_code()===403&&json_decode($body,true)['code']==='FORBIDDEN','unauthorized role is rejected by controller');

putenv('TEST_AUTH_EXECUTION_APPROVED=true');
putenv('TEST_BOOKING_SUBMISSION_APPROVED=true');
putenv('TEST_DB_EXECUTION_APPROVED=false');
draftCheck(!BookingRuntimeFeature::submissionEnabled(),'submission UI/runtime gate remains closed when DB write gate is closed');
putenv('TEST_DB_EXECUTION_APPROVED=true');
draftCheck(BookingRuntimeFeature::submissionEnabled(),'submission UI/runtime gate opens only when all effective switches are true');

session_destroy();
fwrite(STDOUT,'PASS '.$checks.' requester session draft and submission gate checks'.PHP_EOL);
