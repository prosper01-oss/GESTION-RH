<?php

namespace App\Http\Controllers\Api\Pointage;

use App\Enums\PermissionName;
use App\Enums\ScanOutcome;
use App\Http\Controllers\Controller;
use App\Http\Resources\Pointage\AttendanceResource;
use App\Http\Resources\Pointage\PointageEmployeeResource;
use App\Services\Pointage\AttendanceRecorder;
use App\Services\Pointage\KioskCode;
use App\Services\Pointage\QrCode;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * QR mural du poste d'accueil : l'écran affiche un QR renouvelé toutes les 30 secondes,
 * l'agent le scanne avec son téléphone et pointe à son nom.
 */
class KioskController extends Controller
{
    public function __construct(private readonly KioskCode $kioskCode) {}

    /**
     * QR du moment, pour l'écran mural.
     */
    public function code(Request $request): JsonResponse
    {
        Gate::authorize(PermissionName::RecordAttendance->value);

        $current = $this->kioskCode->current();
        $baseUrl = rtrim(config('omit.pointage.kiosk_url') ?: $request->getSchemeAndHttpHost(), '/');
        $url = $baseUrl.'/pointer?c='.$current['code'];

        return response()->json([
            'url' => $url,
            'svg' => QrCode::svg($url, 480),
            'expires_in' => $current['expires_in'],
            'rotation' => $current['rotation'],
        ]);
    }

    /**
     * Échange le code lu sur le mur contre un ticket de quelques minutes, sans connexion :
     * l'agent non connecté a ainsi le temps de saisir son mot de passe.
     */
    public function claim(Request $request): JsonResponse
    {
        $data = $request->validate(['code' => ['required', 'string', 'max:64']]);

        if (! $this->kioskCode->isValid($data['code'])) {
            return response()->json(['ok' => false, 'outcome' => ScanOutcome::QrPerime->value, 'message' => ScanOutcome::QrPerime->label()]);
        }

        return response()->json(['ok' => true, 'claim' => $this->kioskCode->issueClaim()]);
    }

    /**
     * Pointage de l'agent connecté. Un refus répond 200 avec ok = false, comme au poste d'accueil.
     */
    public function checkIn(Request $request, AttendanceRecorder $recorder): JsonResponse
    {
        $data = $request->validate(['claim' => ['required', 'string', 'max:1000']]);

        ['outcome' => $outcome, 'employee' => $employee, 'attendance' => $attendance] = $recorder->recordFromKiosk(
            $request->user(),
            $this->kioskCode->isClaimValid($data['claim']),
        );

        return response()->json([
            'ok' => $outcome === ScanOutcome::Accepte,
            'outcome' => $outcome->value,
            'message' => $outcome->label(),
            'employee' => $employee ? PointageEmployeeResource::make($employee) : null,
            'attendance' => $attendance ? AttendanceResource::make($attendance) : null,
        ]);
    }
}
