<?php

use App\Enums\RequestType;
use App\Http\Controllers\Api\Admin\AuditLogController;
use App\Http\Controllers\Api\Admin\BackupController;
use App\Http\Controllers\Api\Admin\LeaveTypeController as AdminLeaveTypeController;
use App\Http\Controllers\Api\Admin\PermissionTypeController;
use App\Http\Controllers\Api\Admin\PublicHolidayController;
use App\Http\Controllers\Api\Admin\UserController;
use App\Http\Controllers\Api\Admin\UserModuleController;
use App\Http\Controllers\Api\Admin\UserPasswordResetController;
use App\Http\Controllers\Api\Admin\UserRoleController;
use App\Http\Controllers\Api\ApprovalController;
use App\Http\Controllers\Api\ColleagueController;
use App\Http\Controllers\Api\DelegationController;
use App\Http\Controllers\Api\DepartmentController;
use App\Http\Controllers\Api\EmployeeController;
use App\Http\Controllers\Api\EmployeePhotoController;
use App\Http\Controllers\Api\EmployeeStatusController;
use App\Http\Controllers\Api\ExitPassController;
use App\Http\Controllers\Api\ImportController;
use App\Http\Controllers\Api\LeaveBalanceAdjustmentController;
use App\Http\Controllers\Api\LeaveBalanceController;
use App\Http\Controllers\Api\LeaveDayCountController;
use App\Http\Controllers\Api\LeaveRequestController;
use App\Http\Controllers\Api\LeaveTypeController;
use App\Http\Controllers\Api\MeController;
use App\Http\Controllers\Api\MyNotificationController;
use App\Http\Controllers\Api\MyPasswordController;
use App\Http\Controllers\Api\MySignatureController;
use App\Http\Controllers\Api\Paie\PayConfigController;
use App\Http\Controllers\Api\Paie\PayDeclarationController;
use App\Http\Controllers\Api\Paie\PayDossierController;
use App\Http\Controllers\Api\Paie\PayIrsaBracketController;
use App\Http\Controllers\Api\Paie\PayItemController;
use App\Http\Controllers\Api\Paie\PayJournalController;
use App\Http\Controllers\Api\Paie\PayPeriodController;
use App\Http\Controllers\Api\Paie\PayslipController;
use App\Http\Controllers\Api\Paie\PayslipDocumentController;
use App\Http\Controllers\Api\Paie\PayVariableController;
use App\Http\Controllers\Api\Paie\PayVirementController;
use App\Http\Controllers\Api\PermissionQuotaController;
use App\Http\Controllers\Api\PermissionRequestController;
use App\Http\Controllers\Api\Pointage\KioskController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\RequestAttachmentController;
use App\Http\Controllers\Api\RequestController;
use App\Http\Controllers\Api\RequestDocumentController;
use App\Http\Controllers\Api\RequestTransitionController;
use App\Http\Controllers\Api\SessionController;
use App\Http\Middleware\EnsureAccountIsUsable;
use App\Models\EmployeeRequest;
use App\Models\PermissionType;
use Illuminate\Support\Facades\Route;

// Une demande de congé n'est accessible que par les routes des congés.
Route::bind('leave_request', fn (string $value) => EmployeeRequest::where('request_type', RequestType::Conge)->findOrFail($value));
Route::bind('employeeRequest', fn (string $value) => EmployeeRequest::findOrFail($value));

Route::get('/health', fn () => response()->json(['status' => 'ok']))->name('health');

Route::post('/login', [SessionController::class, 'store'])->middleware('throttle:login')->name('login');

// QR mural lu par le téléphone d'un agent pas encore connecté : ticket de quelques minutes pour pointer après connexion.
Route::get('/pointage/kiosk/claim', [KioskController::class, 'claim'])->middleware('throttle:pointage-scan')->name('pointage.kiosk.claim');

Route::middleware(['auth:sanctum', EnsureAccountIsUsable::class])->group(function () {
    Route::post('/logout', [SessionController::class, 'destroy'])->name('logout');

    Route::get('/me', [MeController::class, 'show'])->name('me.show');
    Route::patch('/me/password', [MyPasswordController::class, 'update'])->name('me.password.update');
    Route::get('/me/signature', [MySignatureController::class, 'show'])->name('me.signature.show');
    Route::get('/me/signature/image', [MySignatureController::class, 'image'])->name('me.signature.image');
    Route::post('/me/signature', [MySignatureController::class, 'store'])->name('me.signature.store');
    Route::delete('/me/signature', [MySignatureController::class, 'destroy'])->name('me.signature.destroy');
    Route::get('/me/notifications', [MyNotificationController::class, 'index'])->name('me.notifications.index');
    Route::patch('/me/notifications/{notification}/read', [MyNotificationController::class, 'markAsRead'])->name('me.notifications.read');
    Route::post('/me/notifications/read-all', [MyNotificationController::class, 'markAllAsRead'])->name('me.notifications.read-all');
    Route::get('/me/notification-preferences', [MyNotificationController::class, 'preferences'])->name('me.notification-preferences.show');
    Route::put('/me/notification-preferences', [MyNotificationController::class, 'updatePreferences'])->name('me.notification-preferences.update');

    Route::get('/imports/templates/{type}', [ImportController::class, 'template'])->name('imports.template');
    Route::post('/employees/import', [ImportController::class, 'employees'])->name('employees.import');
    Route::post('/leave-balances/import', [ImportController::class, 'balances'])->name('leave-balances.import');
    Route::apiResource('employees', EmployeeController::class)->except('destroy');
    Route::patch('/employees/{employee}/status', [EmployeeStatusController::class, 'update'])->name('employees.status.update');
    Route::get('/employees/{employee}/photo', [EmployeePhotoController::class, 'show'])->name('employees.photo.show');
    Route::post('/employees/{employee}/photo', [EmployeePhotoController::class, 'store'])->name('employees.photo.store');

    Route::apiResource('departments', DepartmentController::class)->except('destroy');

    Route::get('/colleagues', [ColleagueController::class, 'index'])->name('colleagues.index');
    Route::get('/leave-types', [LeaveTypeController::class, 'index'])->name('leave-types.index');
    Route::get('/leave-days/count', [LeaveDayCountController::class, 'show'])->name('leave-days.count');
    Route::get('/leave-balances/me', [LeaveBalanceController::class, 'mine'])->name('leave-balances.mine');
    Route::get('/leave-balances/me/years', [LeaveBalanceController::class, 'myYearsSummary'])->name('leave-balances.mine.years');
    Route::get('/leave-balances/me/monthly', [LeaveBalanceController::class, 'myMonthly'])->name('leave-balances.mine.monthly');
    Route::get('/leave-balances/{employee}', [LeaveBalanceController::class, 'show'])->name('leave-balances.show');
    Route::get('/leave-balances/{employee}/years', [LeaveBalanceController::class, 'yearsSummary'])->name('leave-balances.years');
    Route::get('/leave-balances/{employee}/monthly', [LeaveBalanceController::class, 'monthly'])->name('leave-balances.monthly');
    Route::get('/requests', [RequestController::class, 'index'])->name('requests.index');
    Route::get('/requests/{employeeRequest}', [RequestController::class, 'show'])->name('requests.show');
    Route::post('/requests/{employeeRequest}/submit', [RequestTransitionController::class, 'submit'])->name('requests.submit');
    Route::post('/requests/{employeeRequest}/cancel', [RequestTransitionController::class, 'cancel'])->name('requests.cancel');
    Route::post('/requests/{employeeRequest}/attachments', [RequestAttachmentController::class, 'store'])->name('requests.attachments.store');
    Route::delete('/requests/{employeeRequest}', [RequestController::class, 'destroy'])->name('requests.destroy');
    Route::get('/requests/{employeeRequest}/pdf', [RequestDocumentController::class, 'show'])->name('requests.pdf');
    Route::get('/leave-requests/{employeeRequest}/pdf', [RequestDocumentController::class, 'show'])->name('leave-requests.pdf');
    Route::get('/permission-requests/{employeeRequest}/pdf', [RequestDocumentController::class, 'show'])->name('permission-requests.pdf');
    Route::get('/exit-passes/{employeeRequest}/pdf', [RequestDocumentController::class, 'show'])->name('exit-passes.pdf');

    Route::get('/leave-requests', [RequestController::class, 'index'])->defaults('type', 'conge')->name('leave-requests.index');
    Route::apiResource('leave-requests', LeaveRequestController::class)->except(['index', 'destroy']);
    Route::delete('/leave-requests/{employeeRequest}', [RequestController::class, 'destroy'])->name('leave-requests.destroy');
    Route::post('/leave-requests/{employeeRequest}/submit', [RequestTransitionController::class, 'submit'])->name('leave-requests.submit');
    Route::post('/leave-requests/{employeeRequest}/cancel', [RequestTransitionController::class, 'cancel'])->name('leave-requests.cancel');
    Route::post('/leave-requests/{employeeRequest}/interrupt', [RequestTransitionController::class, 'interrupt'])->name('leave-requests.interrupt');
    Route::post('/leave-requests/{employeeRequest}/attachments', [RequestAttachmentController::class, 'store'])->name('leave-requests.attachments.store');

    Route::get('/permission-types', fn () => response()->json(['data' => PermissionType::query()->active()->orderBy('requires_details')->orderBy('name')->get()]))->name('permission-types.index');
    Route::get('/permission-quota/me', [PermissionQuotaController::class, 'mine'])->name('permission-quota.mine');
    Route::get('/permission-quota/{employee}', [PermissionQuotaController::class, 'show'])->name('permission-quota.show');
    Route::get('/permission-requests', [RequestController::class, 'index'])->defaults('type', 'permission')->name('permission-requests.index');
    Route::post('/permission-requests', [PermissionRequestController::class, 'store'])->name('permission-requests.store');
    Route::put('/permission-requests/{employeeRequest}', [PermissionRequestController::class, 'update'])->name('permission-requests.update');

    Route::get('/exit-passes', [RequestController::class, 'index'])->defaults('type', 'sortie')->name('exit-passes.index');
    Route::post('/exit-passes', [ExitPassController::class, 'store'])->name('exit-passes.store');
    Route::put('/exit-passes/{employeeRequest}', [ExitPassController::class, 'update'])->name('exit-passes.update');
    Route::post('/exit-passes/{employeeRequest}/record-departure', [ExitPassController::class, 'recordDeparture'])->name('exit-passes.record-departure');
    Route::post('/exit-passes/{employeeRequest}/record-return', [ExitPassController::class, 'recordReturn'])->name('exit-passes.record-return');

    Route::get('/delegations', [DelegationController::class, 'index'])->name('delegations.index');
    Route::get('/delegations/candidates', [DelegationController::class, 'candidates'])->name('delegations.candidates');
    Route::post('/delegations', [DelegationController::class, 'store'])->name('delegations.store');
    Route::delete('/delegations/{delegation}', [DelegationController::class, 'destroy'])->name('delegations.destroy');

    Route::get('/reports/dashboard', [ReportController::class, 'dashboard'])->name('reports.dashboard');
    Route::get('/reports/absences', [ReportController::class, 'absences'])->name('reports.absences');
    Route::get('/reports/absences/export', [ReportController::class, 'exportAbsences'])->name('reports.absences.export');
    Route::get('/reports/staff/export', [ReportController::class, 'exportStaff'])->name('reports.staff.export');

    Route::get('/approvals/pending', [ApprovalController::class, 'pending'])->name('approvals.pending');
    Route::post('/requests/{employeeRequest}/decision', [RequestTransitionController::class, 'decide'])->name('requests.decision');
    Route::post('/requests/{employeeRequest}/finalize', [RequestTransitionController::class, 'finalize'])->name('requests.finalize');
    Route::post('/requests/{employeeRequest}/complete', [RequestTransitionController::class, 'complete'])->name('requests.complete');

    Route::get('/attachments/{attachment}', [RequestAttachmentController::class, 'show'])->name('attachments.show');
    Route::delete('/attachments/{attachment}', [RequestAttachmentController::class, 'destroy'])->name('attachments.destroy');

    Route::post('/leave-balances/{employee}/adjustments', [LeaveBalanceAdjustmentController::class, 'store'])->name('leave-balances.adjustments.store');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::apiResource('users', UserController::class)->only(['index', 'store']);
        Route::patch('/users/{user}/roles', [UserRoleController::class, 'update'])->name('users.roles.update');
        Route::put('/users/{user}/modules', [UserModuleController::class, 'update'])->name('users.modules.update');
        Route::post('/users/{user}/reset-password', [UserPasswordResetController::class, 'store'])->name('users.password.reset');
        Route::get('/audit-logs', [AuditLogController::class, 'index'])->name('audit-logs.index');
        Route::apiResource('leave-types', AdminLeaveTypeController::class)->only(['index', 'store', 'update']);
        Route::apiResource('public-holidays', PublicHolidayController::class)->except('show');
        Route::apiResource('permission-types', PermissionTypeController::class)->only(['index', 'store', 'update']);
        Route::get('/backups', [BackupController::class, 'index'])->name('backups.index');
        Route::post('/backups', [BackupController::class, 'store'])->middleware('throttle:3,10')->name('backups.store');
        Route::get('/backups/{name}/download', [BackupController::class, 'download'])->name('backups.download');
        Route::post('/backups/{name}/restore', [BackupController::class, 'restore'])->middleware('throttle:10,5')->name('backups.restore');
        Route::delete('/backups/{name}', [BackupController::class, 'destroy'])->name('backups.destroy');
    });

    Route::prefix('pharma')->name('pharma.')->group(base_path('routes/pharma.php'));

    Route::prefix('pointage')->name('pointage.')->group(base_path('routes/pointage.php'));

    Route::prefix('paie')->name('paie.')->group(function () {
        Route::get('/items', [PayItemController::class, 'index'])->name('items.index');
        Route::post('/items', [PayItemController::class, 'store'])->name('items.store');
        Route::put('/items/{pay_item}', [PayItemController::class, 'update'])->name('items.update');

        Route::get('/configs', [PayConfigController::class, 'index'])->name('configs.index');
        Route::post('/configs', [PayConfigController::class, 'store'])->name('configs.store');

        Route::get('/irsa-brackets', [PayIrsaBracketController::class, 'index'])->name('irsa-brackets.index');
        Route::post('/irsa-brackets', [PayIrsaBracketController::class, 'store'])->name('irsa-brackets.store');

        Route::get('/employees', [PayDossierController::class, 'index'])->name('dossier.employees');
        Route::get('/employees/{employee}/dossier', [PayDossierController::class, 'show'])->name('dossier.show');
        Route::put('/employees/{employee}/dossier', [PayDossierController::class, 'upsert'])->name('dossier.upsert');

        Route::get('/periods', [PayPeriodController::class, 'index'])->name('periods.index');
        Route::post('/periods', [PayPeriodController::class, 'store'])->name('periods.store');
        Route::get('/periods/{payPeriod}', [PayPeriodController::class, 'show'])->name('periods.show');
        Route::post('/periods/{payPeriod}/calculate', [PayPeriodController::class, 'calculate'])->name('periods.calculate');
        Route::post('/periods/{payPeriod}/validate', [PayPeriodController::class, 'validate'])->name('periods.validate');
        Route::post('/periods/{payPeriod}/close', [PayPeriodController::class, 'close'])->name('periods.close');

        Route::get('/periods/{payPeriod}/charges', [PayPeriodController::class, 'charges'])->name('periods.charges');
        Route::get('/periods/{payPeriod}/variables', [PayVariableController::class, 'index'])->name('periods.variables.index');
        Route::post('/periods/{payPeriod}/variables', [PayVariableController::class, 'store'])->name('periods.variables.store');
        Route::delete('/periods/{payPeriod}/variables/{payVariable}', [PayVariableController::class, 'destroy'])->name('periods.variables.destroy');

        Route::get('/periods/{payPeriod}/journal', [PayJournalController::class, 'export'])->name('periods.journal');
        Route::get('/periods/{payPeriod}/declarations/{type}', [PayDeclarationController::class, 'export'])->name('periods.declarations');
        Route::get('/periods/{payPeriod}/virements', [PayVirementController::class, 'export'])->name('periods.virements');

        Route::get('/me/payslips', [PayslipController::class, 'mine'])->name('me.payslips');
        Route::get('/payslips/{payslip}', [PayslipController::class, 'show'])->name('payslips.show');
        Route::get('/payslips/{payslip}/pdf', [PayslipDocumentController::class, 'download'])->name('payslips.pdf');
    });
});
