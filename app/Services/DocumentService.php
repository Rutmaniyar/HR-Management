<?php

namespace App\Services;

use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Security;
use App\Core\Validator;
use App\Policies\DocumentPolicy;
use RuntimeException;

final class DocumentService
{
    public static function store(array $file, int $employeeId, int $documentTypeId, array $meta): int
    {
        if (!Database::fetch('SELECT id FROM employees WHERE id = ? AND deleted_at IS NULL', [$employeeId])) {
            throw new RuntimeException('Select a valid employee.');
        }
        $documentType = Database::fetch('SELECT * FROM document_types WHERE id = ? AND status = "active"', [$documentTypeId]);
        if (!$documentType) {
            throw new RuntimeException('Select a valid document type.');
        }
        $issueDate = is_scalar($meta['issue_date'] ?? null) ? trim((string) $meta['issue_date']) : '';
        $expiryDate = is_scalar($meta['expiry_date'] ?? null) ? trim((string) $meta['expiry_date']) : '';
        if (($issueDate !== '' && !Validator::date($issueDate)) || ($expiryDate !== '' && !Validator::date($expiryDate))) {
            throw new RuntimeException('Enter valid issue and expiry dates.');
        }
        if ($issueDate !== '' && $expiryDate !== '' && $expiryDate < $issueDate) {
            throw new RuntimeException('Expiry date cannot be before issue date.');
        }
        if (!empty($documentType['requires_expiry']) && $expiryDate === '') {
            throw new RuntimeException('An expiry date is required for this document type.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Choose a file and try the upload again.');
        }

        $configuredMax = (int) Config::get('upload_max_mb', 10);
        $typeMax = (int) ($documentType['max_size_mb'] ?? 0);
        $maxBytes = ($typeMax > 0 ? min($configuredMax, $typeMax) : $configuredMax) * 1024 * 1024;
        if (($file['size'] ?? 0) < 1 || ($file['size'] ?? 0) > $maxBytes) {
            throw new RuntimeException('The selected file is empty or exceeds the upload limit. Choose a smaller file.');
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($file['tmp_name']);
        if (!in_array($mime, Config::get('allowed_upload_mimes', []), true)) {
            throw new RuntimeException('This file type is not supported. Choose an allowed image, PDF, or Word document.');
        }
        $typeMimes = array_filter(array_map('trim', explode(',', (string) ($documentType['allowed_mimes'] ?? ''))));
        if ($typeMimes && !in_array($mime, $typeMimes, true)) {
            throw new RuntimeException('This file type is not allowed for the selected document type.');
        }

        $extension = Security::extensionForMime($mime);
        if ($extension === null) {
            throw new RuntimeException('This file type is not supported. Choose an allowed image, PDF, or Word document.');
        }

        $originalName = Security::safeFilename((string) $file['name'], 'document.' . $extension);
        $safeName = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativeDir = 'storage/uploads/documents/' . date('Y/m');
        $absoluteDir = base_path($relativeDir);
        if (!is_dir($absoluteDir)) {
            mkdir($absoluteDir, 0755, true);
        }

        $absolutePath = $absoluteDir . '/' . $safeName;
        if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
            throw new RuntimeException('Could not store uploaded file.');
        }

        try {
            $id = Database::transaction(function () use ($employeeId, $documentTypeId, $originalName, $safeName, $relativeDir, $file, $mime, $meta, $issueDate, $expiryDate): int {
                if (!Auth::can('manage_documents') && !Auth::can('manage_employees')) {
                    Database::query('SELECT id FROM employees WHERE id = ? FOR UPDATE', [$employeeId]);
                    $used = Database::fetch('SELECT COUNT(*) AS total FROM employee_documents WHERE employee_id = ?', [$employeeId]);
                    if ((int) ($used['total'] ?? 0) >= max(1, (int) Config::get('upload_records_per_employee', 100))) {
                        throw new RuntimeException('This employee has reached the retained document upload limit. Contact HR.');
                    }
                }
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
                        $issueDate ?: null,
                        $expiryDate ?: null,
                        DocumentPolicy::normalizeVisibility($meta['visibility'] ?? null),
                        $meta['uploaded_by'],
                    ]
                );

                if ($expiryDate !== '') {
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

    public static function storeCompany(array $file, array $meta): int
    {
        $title = is_scalar($meta['title'] ?? null) ? trim((string) $meta['title']) : '';
        $category = is_scalar($meta['category'] ?? null) ? trim((string) $meta['category']) : '';
        $version = is_scalar($meta['version'] ?? null) ? trim((string) $meta['version']) : '';
        $replaces = (int) ($meta['replaces_id'] ?? 0);
        if ($replaces && $version === '') {
            throw new RuntimeException('Enter a new version for the replacement document.');
        }
        if ($title === '' || mb_strlen($title) > 190 || mb_strlen($category) > 120 || mb_strlen($version) > 40) {
            throw new RuntimeException('Enter a valid document title, category, and version.');
        }
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new RuntimeException('Choose a company document and try the upload again.');
        }
        $maxBytes = (int) Config::get('upload_max_mb', 10) * 1024 * 1024;
        if (($file['size'] ?? 0) < 1 || ($file['size'] ?? 0) > $maxBytes) {
            throw new RuntimeException('The selected file is empty or exceeds the upload limit.');
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
        if (!in_array($mime, Config::get('allowed_upload_mimes', []), true)) {
            throw new RuntimeException('This company document type is not supported.');
        }
        $extension = Security::extensionForMime($mime);
        if ($extension === null) {
            throw new RuntimeException('This company document type is not supported.');
        }
        $originalName = Security::safeFilename((string) $file['name'], 'company-document.' . $extension);
        $storedName = bin2hex(random_bytes(16)) . '.' . $extension;
        $relativeDir = 'storage/uploads/company-documents/' . date('Y/m');
        $absoluteDir = base_path($relativeDir);
        if (!is_dir($absoluteDir)) {
            mkdir($absoluteDir, 0755, true);
        }
        $absolutePath = $absoluteDir . '/' . $storedName;
        if (!move_uploaded_file($file['tmp_name'], $absolutePath)) {
            throw new RuntimeException('Could not store the company document.');
        }
        try {
            $digest = hash_file('sha256', $absolutePath);
            if (!$digest) {
                throw new RuntimeException('Could not verify the uploaded file.');
            }
            return Database::transaction(static function () use ($replaces, $version, $meta, $title, $category, $originalName, $relativeDir, $storedName, $file, $mime, $digest): int {
                $required = !empty($meta['requires_acknowledgement']);
                if ($replaces) {
                    $previous = Database::fetch(
                        'SELECT version, requires_acknowledgement FROM company_documents
                         WHERE id = ? AND status = "published" AND deleted_at IS NULL FOR UPDATE',
                        [$replaces]
                    );
                    if (!$previous || strcasecmp((string) $previous['version'], $version) === 0) {
                        throw new RuntimeException('Choose a current document and enter a different version.');
                    }
                    $required = $required || $previous['requires_acknowledgement'];
                    Database::query('UPDATE company_documents SET status = "archived" WHERE id = ?', [$replaces]);
                }
                $id = Database::insert(
                    'INSERT INTO company_documents
                     (title, category, version, original_file_name, file_path, file_size, mime_type, requires_acknowledgement, status, uploaded_by, published_at, created_at, updated_at, replaces_id, content_sha256)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, "published", ?, NOW(), NOW(), NOW(), ?, ?)',
                    [$title, $category ?: null, $version === '' ? null : $version, $originalName, $relativeDir . '/' . $storedName, $file['size'], $mime, (int) $required, $meta['uploaded_by'] ?? null, $replaces ?: null, $digest]
                );
                ActivityLogger::log(null, 'company_document_published', 'document_id', $replaces ?: null, $id);
                return $id;
            });
        } catch (\Throwable $exception) {
            @unlink($absolutePath);
            throw $exception;
        }
    }
}
