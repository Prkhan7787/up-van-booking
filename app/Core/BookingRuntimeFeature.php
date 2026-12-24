<?php
declare(strict_types=1);
namespace App\Core;

use App\Database\ConnectionFactory;
use App\Modules\Booking\BookingSubmissionService;
use App\Modules\Booking\BookingApprovalService;
use App\Modules\Booking\OfficerBookingDeletionService;
use App\Modules\Booking\BookingRequestDeletionService;
use App\Repositories\PdoBookingSubmissionRepository;
use App\Repositories\PdoBookingRequestDeletionRepository;
use App\Modules\Booking\RequesterDraftService;
use App\Repositories\PdoRequesterDraftRepository;

/** Test-only feature switches keep unfinished booking flows separately gated. */
final class BookingRuntimeFeature
{
    public static function submissionEnabled(): bool
    {
        return AuthFeature::testExecutionEnabled()
            && Env::get('TEST_DB_EXECUTION_APPROVED') === 'true'
            && Env::get('TEST_BOOKING_SUBMISSION_APPROVED') === 'true';
    }
    public static function submissionEmailEnabled(): bool
    {
        return Env::get('BOOKING_SUBMISSION_EMAIL_ENABLED', 'false') === 'true';
    }

    public static function requesterDraftDeleteEnabled(): bool
    {
        return AuthFeature::testExecutionEnabled()
            && Env::get('TEST_DB_EXECUTION_APPROVED') === 'true'
            && Env::get('TEST_BOOKING_REQUESTER_DRAFT_DELETE_APPROVED') === 'true'
            && \App\Database\BookingSoftDelete::expected();
    }
    public static function requesterDraftDeleteService(): ?RequesterDraftService
    {
        if (!self::requesterDraftDeleteEnabled()) return null;
        $config=ConnectionFactory::config('auth_test');
        if ($config['host']!=='127.0.0.1' || (int)$config['port']!==3306
            || $config['database']!==\App\Database\RuntimeDatabase::name() || $config['username']!=='up_van_auth_test') {
            throw new \App\Core\RequesterBookingUnavailableException();
        }
        try {
            $db=ConnectionFactory::connect('auth_test');
            if ($db->query('SELECT @@server_uuid')->fetchColumn()!==\App\Database\RuntimeDatabase::serverUuid()) {
                throw new \RuntimeException('BOOKING_DRAFT_DELETE_TARGET_REJECTED');
            }
            return new RequesterDraftService(new PdoRequesterDraftRepository($db,'draft_delete'));
        } catch (\Throwable) {
            throw new \App\Core\RequesterBookingUnavailableException();
        }
    }
    public static function requesterSubmittedDeleteEnabled(): bool
    {
        return AuthFeature::testExecutionEnabled()
            && Env::get('TEST_DB_EXECUTION_APPROVED') === 'true'
            && Env::get('TEST_BOOKING_REQUESTER_SUBMITTED_DELETE_APPROVED') === 'true'
            && \App\Database\BookingSoftDelete::expected();
    }
    public static function requesterSubmittedDeleteService(): ?RequesterDraftService
    {
        if (!self::requesterSubmittedDeleteEnabled()) return null;
        $config=ConnectionFactory::config('auth_test');
        if ($config['host']!=='127.0.0.1' || (int)$config['port']!==3306
            || $config['database']!==\App\Database\RuntimeDatabase::name() || $config['username']!=='up_van_auth_test') {
            throw new \App\Core\RequesterBookingUnavailableException();
        }
        try {
            $db=ConnectionFactory::connect('auth_test');
            if ($db->query('SELECT @@server_uuid')->fetchColumn()!==\App\Database\RuntimeDatabase::serverUuid()) {
                throw new \RuntimeException('BOOKING_SUBMITTED_DELETE_TARGET_REJECTED');
            }
            return new RequesterDraftService(new PdoRequesterDraftRepository($db,'submitted_delete'));
        } catch (\Throwable) {
            throw new \App\Core\RequesterBookingUnavailableException();
        }
    }
    public static function officerReadEnabled(): bool
    {
        return AuthFeature::testExecutionEnabled() && Env::get('TEST_BOOKING_OFFICER_READ_APPROVED')==='true';
    }
    public static function submissionService(): ?BookingSubmissionService
    {
        if(!self::submissionEnabled())return null;
        return new BookingSubmissionService(new PdoBookingSubmissionRepository(ConnectionFactory::connect('auth_test'),'submit'));
    }
    public static function officerService(): ?BookingSubmissionService
    {
        if(!self::officerReadEnabled())return null;
        return new BookingSubmissionService(new PdoBookingSubmissionRepository(ConnectionFactory::connect('auth_test'),'read'));
    }
    public static function officerEditEnabled():bool
    {
        return AuthFeature::testExecutionEnabled() && Env::get('TEST_DB_EXECUTION_APPROVED')==='true' && Env::get('TEST_BOOKING_OFFICER_EDIT_APPROVED')==='true';
    }
    public static function officerEditService():?BookingSubmissionService
    {
        if(!self::officerEditEnabled())return null;
        return new BookingSubmissionService(new PdoBookingSubmissionRepository(ConnectionFactory::connect('auth_test'),'officer_edit'));
    }

    public static function approvalEnabled(): bool
    {
        return self::officerReadEnabled() && Env::get('TEST_DB_EXECUTION_APPROVED') === 'true'
            && Env::get('TEST_BOOKING_APPROVAL_APPROVED') === 'true';
    }

    /** Explicit, read-only diagnostic switch restricted to a loopback test request. */
    public static function decisionDiagnosticsEnabled(): bool
    {
        if (!AuthFeature::testExecutionEnabled() || Env::get('TEST_BOOKING_DECISION_DIAGNOSTICS') !== 'true') return false;
        $loopback = static function (string $ip): bool {
            $ip = strtolower(trim($ip, '[] '));
            if (str_starts_with($ip, '::ffff:')) $ip = substr($ip, 7);
            return in_array($ip, ['127.0.0.1', '::1'], true);
        };
        $httpHost = 'http://' . (string)($_SERVER['HTTP_HOST'] ?? '');
        $host = strtolower((string)parse_url($httpHost, PHP_URL_HOST));
        $port = parse_url($httpHost, PHP_URL_PORT);
        return $loopback((string)($_SERVER['REMOTE_ADDR'] ?? ''))
            && $loopback((string)($_SERVER['SERVER_ADDR'] ?? ''))
            && in_array($host, ['127.0.0.1', 'localhost', '::1'], true)
            && $port === 8088;
    }

    public static function approvalService(string $capability): ?BookingApprovalService
    {
        $enabled = match ($capability) {
            'read'=>self::officerReadEnabled(),
            'forward','officer_result'=>self::officerReadEnabled() && self::officerEditEnabled(),
            'section3_draft'=>self::approvalEnabled(),
            'sign'=>self::officerReadEnabled() && Env::get('TEST_DB_EXECUTION_APPROVED') === 'true'
                && Env::get('TEST_BOOKING_SIGNATURE_APPROVED') === 'true',
            default=>false,
        };
        if (!$enabled) return null;
        $config = ConnectionFactory::config('auth_test');
        if ($config['host'] !== '127.0.0.1' || (int)$config['port'] !== 3306) {
            throw new \RuntimeException('BOOKING_APPROVAL_TARGET_REJECTED');
        }
        $db = ConnectionFactory::connect('auth_test');
        if ($db->query('SELECT @@server_uuid')->fetchColumn() !== \App\Database\RuntimeDatabase::serverUuid()) {
            throw new \RuntimeException('BOOKING_APPROVAL_TARGET_REJECTED');
        }
        $authorities = json_decode(Env::get('TEST_BOOKING_APPROVAL_AUTHORITIES', '{}'), true, 8);
        return new BookingApprovalService(new PdoBookingSubmissionRepository($db, $capability), is_array($authorities) ? $authorities : []);
    }

    public static function officerDeleteService(): ?OfficerBookingDeletionService
    {
        if (!self::officerReadEnabled() || Env::get('TEST_DB_EXECUTION_APPROVED') !== 'true'
            || Env::get('TEST_BOOKING_OFFICER_DELETE_APPROVED') !== 'true') return null;

        if (!\App\Database\BookingSoftDelete::expected()) return null;
        $config = ConnectionFactory::config('auth_test');
        if ((int)$config['port'] !== 3306) throw new \RuntimeException('BOOKING_DELETE_TARGET_REJECTED');
        $db = ConnectionFactory::connect('auth_test');
        if ($db->query('SELECT @@server_uuid')->fetchColumn() !== \App\Database\RuntimeDatabase::serverUuid()) {
            throw new \RuntimeException('BOOKING_DELETE_TARGET_REJECTED');
        }
        return new OfficerBookingDeletionService(
            new PdoBookingSubmissionRepository($db, 'officer_delete')
        );
    }

    /** New all-status deletion remains closed until its separate process gate is approved. */
    public static function allStatusDeleteEnabled(): bool
    {
        return AuthFeature::testExecutionEnabled()
            && Env::get('TEST_DB_EXECUTION_APPROVED') === 'true'
            && Env::get('TEST_BOOKING_ALL_STATUS_DELETE_APPROVED') === 'true'
            && \App\Database\BookingSoftDelete::expected();
    }

    public static function allStatusDeleteService(): ?BookingRequestDeletionService
    {
        if (!self::allStatusDeleteEnabled()) return null;
        $config = ConnectionFactory::config('auth_test');
        if ($config['host'] !== '127.0.0.1' || (int)$config['port'] !== 3306
            || $config['database'] !== \App\Database\RuntimeDatabase::name() || $config['username'] !== 'up_van_auth_test') {
            return null;
        }
        try {
            $db = ConnectionFactory::connect('auth_test');
            if ($db->query('SELECT @@server_uuid')->fetchColumn() !== \App\Database\RuntimeDatabase::serverUuid()) {
                throw new \RuntimeException('BOOKING_DELETE_TARGET_REJECTED');
            }
            return new BookingRequestDeletionService(new PdoBookingRequestDeletionRepository($db));
        } catch (\Throwable) {
            return null;
        }
    }
}
