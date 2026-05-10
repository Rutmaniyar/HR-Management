<?php

namespace App\Services;

use App\Core\Config;
use App\Core\Database;
use App\Core\Security;
use App\Policies\DocumentPolicy;
use RuntimeException;

final class DocumentService
{
    public static function store(array $file, int $employeeId, int $documentTypeId, array $meta): int
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Upload failed.');
        }

        $maxBytes = (int) Config::get('upload_max_mb', 10) * 1024 * 1024;
        if (($file['size'] ?? 0) > $maxBytes) {
            throw new RuntimeException('File exceeds the configured upload limit.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, Config::get('allowed_upload_mimes', []), true)) {
            throw new RuntimeException('File type is not allowed.');
        }

        $extension = Security::extensionForMime($mime);
        if ($extension === null) {
            throw new RuntimeException('File type is not allowed.');
        }

        $originalName = Security::safeFilename((string) $file['name'], 'document.' . $extension);
        $safeName = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativeDir = 'storage/uploads/documents/' . date('Y/m');
        $absoluteDir = BASE_PATH . '/' . $relativeDir;
        if (!is_dir($absoluteDir)) {
            mkdir($absoluteDir, 0755, true);
        }

        $absolutePath = $absoluteDir . '/' . $safeName;
        if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
            throw new RuntimeException('Could not store uploaded file.');
        }

        try {
            $id = Database::transaction(function () use ($employeeId, $documentTypeId, $originalName, $safeName, $relativeDir, $file, $mime, $meta): int {
                $documentId = Database::insert(
                    'INSERT INTO employee_documents
                     (employee_id, document_type_id, original_file_name, stored_file_name, file_path, file_size, mime_type,
                      issue_date, expiry_date, visibility, uploaded_by, uploaded_at, created_at, updated_at)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW(), NOW(), NOW())',
                    [
                        $employeeId,
                        $documentTypeId,
                        $originalName,
                        $safeName,
                        $relativeDir . '/' . $safeName,
                        $file['size'],
                        $mime,
                        $meta['issue_date'] ?: null,
                        $meta['expiry_date'] ?: null,
                        DocumentPolicy::normalizeVisibility($meta['visibility'] ?? null),
                        $meta['uploaded_by'],
                    ]
                );

                if (!empty($meta['expiry_date'])) {
                    Database::query(
                        'UPDATE document_expiry_notifications SET status = "resolved", resolved_at = NOW(), resolved_by = ?
                         WHERE employee_id = ? AND document_type_id = ? AND status != "resolved"',
                        [$meta['uploaded_by'], $employeeId, $documentTypeId]
                    );
                }

                ActivityLogger::log($employeeId, 'document_uploaded', 'document_type_id', null, $documentTypeId, $originalName);

                return $documentId;
            });
        } catch (\Throwable $exception) {
            if (is_file($absolutePath)) {
                @unlink($absolutePath);
            }

            throw $exception;
        }

        return $id;
    }
}
