<?php
namespace App\Services;

use App\Core\Database;

final class JobStatus
{
    public static function track(string $job): void
    {
        Database::query('INSERT INTO job_status (job, started_at) VALUES (?,NOW())
            ON DUPLICATE KEY UPDATE started_at=NOW(), completed_at=NULL, failed_at=NULL', [$job]);
        register_shutdown_function(static function () use ($job): void {
            Database::query('UPDATE job_status SET failed_at=NOW() WHERE job=? AND completed_at IS NULL', [$job]);
        });
    }

    public static function complete(string $job): void
    {
        Database::query('UPDATE job_status SET completed_at=NOW(),failed_at=NULL WHERE job=?', [$job]);
    }
}
