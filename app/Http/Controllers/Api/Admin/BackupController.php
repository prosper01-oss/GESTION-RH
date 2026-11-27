<?php

namespace App\Http\Controllers\Api\Admin;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Backup\BackupService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class BackupController extends Controller
{
    public function index(BackupService $backups): JsonResponse
    {
        Gate::authorize(PermissionName::ManageBackups->value);

        $lastFailure = AuditLog::query()->where('action', 'backup.failed')->latest('id')->first();
        $lastSuccess = AuditLog::query()->where('action', 'backup.created')->latest('id')->first();
        $list        = $backups->list();
        $totalSize   = array_sum(array_column($list, 'size'));

        return response()->json([
            'data'            => $list,
            'total_size'      => $totalSize,
            'copy_configured' => config('omit.backup.copy_path') !== null,
            'retention_days'  => config('omit.backup.retention_days'),
            'schedule'        => config('omit.backup.schedule', 'daily@23:30'),
            'last_success_at' => $lastSuccess?->created_at,
            'last_failure'    => $lastFailure && (! $lastSuccess || $lastFailure->id > $lastSuccess->id)
                ? ['at' => $lastFailure->created_at, 'error' => $lastFailure->new_values['error'] ?? null]
                : null,
        ]);
    }

    public function store(): JsonResponse
    {
        Gate::authorize(PermissionName::ManageBackups->value);

        $exitCode = Artisan::call('omit:backup');

        return $exitCode === 0
            ? response()->json(['message' => 'Sauvegarde effectuée avec succès.'], 201)
            : response()->json(['message' => trim(Artisan::output())], 500);
    }

    public function download(string $name): StreamedResponse
    {
        Gate::authorize(PermissionName::ManageBackups->value);

        // Sécurité : nom de fichier uniquement, pas de path traversal
        $safeName = basename($name);
        if (! preg_match('/^omit-backup-\d{8}-\d{6}\.tar\.gz$/', $safeName)) {
            abort(400, 'Nom d\'archive invalide.');
        }

        $path = rtrim((string) config('omit.backup.path'), '/') . '/' . $safeName;

        if (! File::exists($path)) {
            abort(404, 'Archive introuvable.');
        }

        AuditLog::record('backup.downloaded', newValues: ['file' => $safeName]);

        return response()->streamDownload(function () use ($path) {
            $handle = fopen($path, 'rb');
            while (! feof($handle)) {
                echo fread($handle, 8192);
                flush();
            }
            fclose($handle);
        }, $safeName, [
            'Content-Type'        => 'application/gzip',
            'Content-Length'      => File::size($path),
            'Content-Disposition' => 'attachment; filename="' . $safeName . '"',
        ]);
    }

    public function restore(Request $request, BackupService $backups): JsonResponse
    {
        Gate::authorize(PermissionName::ManageBackups->value);

        $safeName = basename((string) $request->route('name'));
        if (! preg_match('/^omit-backup-\d{8}-\d{6}\.tar\.gz$/', $safeName)) {
            abort(400, 'Nom d\'archive invalide.');
        }

        if ($request->input('confirmation') !== 'RESTAURER') {
            abort(422, 'Confirmation invalide. Envoyez confirmation=RESTAURER pour procéder.');
        }

        $path = rtrim((string) config('omit.backup.path'), '/') . '/' . $safeName;
        if (! File::exists($path)) {
            abort(404, 'Archive introuvable.');
        }

        try {
            $manifest = $backups->restore($path);
        } catch (\Throwable $e) {
            AuditLog::record('backup.restore_failed', newValues: ['file' => $safeName, 'error' => $e->getMessage()]);
            return response()->json(['message' => 'Restauration échouée : ' . $e->getMessage()], 500);
        }

        AuditLog::record('backup.restored', newValues: ['file' => $safeName, 'backup_date' => $manifest['created_at'] ?? null]);

        return response()->json([
            'message'     => 'Restauration effectuée avec succès.',
            'backup_date' => $manifest['created_at'] ?? null,
        ]);
    }

    public function destroy(string $name): JsonResponse
    {
        Gate::authorize(PermissionName::ManageBackups->value);

        $safeName = basename($name);
        if (! preg_match('/^omit-backup-\d{8}-\d{6}\.tar\.gz$/', $safeName)) {
            abort(400, 'Nom d\'archive invalide.');
        }

        $path = rtrim((string) config('omit.backup.path'), '/') . '/' . $safeName;

        if (! File::exists($path)) {
            abort(404, 'Archive introuvable.');
        }

        File::delete($path);
        AuditLog::record('backup.deleted', newValues: ['file' => $safeName]);

        return response()->json(['message' => 'Archive supprimée.']);
    }
}
