<?php

use App\Http\Controllers\Api\Pointage\AttendanceCorrectionController;
use App\Http\Controllers\Api\Pointage\AttendanceDayController;
use App\Http\Controllers\Api\Pointage\AttendanceReportController;
use App\Http\Controllers\Api\Pointage\BadgeController;
use App\Http\Controllers\Api\Pointage\KioskController;
use App\Http\Controllers\Api\Pointage\OvertimeController;
use App\Http\Controllers\Api\Pointage\ScanController;
use App\Http\Controllers\Api\Pointage\WorkScheduleController;
use Illuminate\Support\Facades\Route;

/*
| Module Admin de sécurité : pointage du personnel par badge QR code.
| Préfixe /api/v1/pointage, noms « pointage.* » (voir routes/api.php).
*/

Route::get('/work-schedules', [WorkScheduleController::class, 'index'])->name('work-schedules.index');
Route::post('/work-schedules', [WorkScheduleController::class, 'store'])->name('work-schedules.store');
Route::put('/work-schedules/{workSchedule}', [WorkScheduleController::class, 'update'])->name('work-schedules.update');
Route::post('/work-schedules/{workSchedule}/assign', [WorkScheduleController::class, 'assign'])->name('work-schedules.assign');

Route::get('/badges', [BadgeController::class, 'index'])->name('badges.index');
Route::get('/badges/print', [BadgeController::class, 'print'])->name('badges.print');
Route::get('/badges/{badge}/qr', [BadgeController::class, 'qr'])->name('badges.qr');
Route::post('/badges/{badge}/lost', [BadgeController::class, 'lost'])->name('badges.lost');
Route::post('/badges/{badge}/deactivate', [BadgeController::class, 'deactivate'])->name('badges.deactivate');
Route::get('/employees/{employee}/badges', [BadgeController::class, 'history'])->name('employees.badges.index');
Route::post('/employees/{employee}/badges', [BadgeController::class, 'store'])->name('employees.badges.store');

Route::post('/scans', [ScanController::class, 'store'])->middleware('throttle:pointage-scan')->name('scans.store');
Route::post('/attendances/manual', [ScanController::class, 'manual'])->name('attendances.manual');
Route::get('/attendances/today', [ScanController::class, 'today'])->name('attendances.today');
Route::get('/employees', [ScanController::class, 'employees'])->name('employees.index');
Route::get('/kiosk/code', [KioskController::class, 'code'])->name('kiosk.code');
Route::post('/kiosk/check-in', [KioskController::class, 'checkIn'])->middleware('throttle:pointage-scan')->name('kiosk.check-in');
Route::get('/employees/{employee}/photo', [ScanController::class, 'photo'])->name('employees.photo');

Route::get('/days', [AttendanceDayController::class, 'index'])->name('days.index');
Route::get('/employees/{employee}/days', [AttendanceDayController::class, 'employee'])->name('employees.days');
Route::get('/employees/{employee}/corrections', [AttendanceCorrectionController::class, 'index'])->name('employees.corrections');
Route::post('/attendances', [AttendanceCorrectionController::class, 'store'])->name('attendances.store');
Route::put('/attendances/{attendance}', [AttendanceCorrectionController::class, 'update'])->name('attendances.update');
Route::delete('/attendances/{attendance}', [AttendanceCorrectionController::class, 'destroy'])->name('attendances.destroy');
Route::get('/overtime', [OvertimeController::class, 'index'])->name('overtime.index');
Route::post('/overtime', [OvertimeController::class, 'decide'])->name('overtime.decide');

Route::get('/dashboard', [AttendanceReportController::class, 'dashboard'])->name('dashboard');
Route::get('/reports/{report}', [AttendanceReportController::class, 'show'])->name('reports.show');
Route::get('/reports/{report}/export', [AttendanceReportController::class, 'export'])->name('reports.export');
