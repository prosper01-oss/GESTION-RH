<?php

namespace App\Services\Pointage;

use App\Models\Badge;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as DomPdf;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Badges au format carte CR80 (85,6 × 54 mm), recto puis verso pour chaque agent (section 4).
 */
class BadgeDocument
{
    /**
     * Carte portrait (54 × 85,6 mm) en points — format badge vertical.
     */
    private const CARD_SIZE = [0, 0, 153.07, 242.65];

    private const DEFAULT_COLOR = '#64748b';

    /**
     * @param  Collection<int, Badge>  $badges
     */
    public function pdf(Collection $badges): DomPdf
    {
        $badges->loadMissing('employee.department');
        $logo = 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents(resource_path('images/logo-omit.jpg')));

        $cards = $badges->map(fn (Badge $badge): array => [
            'badge' => $badge,
            'employee' => $badge->employee,
            'color' => $badge->employee->department?->color ?: self::DEFAULT_COLOR,
            'photo' => $this->photo($badge->employee->photo_path),
            'qr' => 'data:image/png;base64,'.base64_encode(QrCode::png($badge->qrPayload())),
        ]);

        return Pdf::loadView('pdf.badge', [
            'cards' => $cards,
            'logo' => $logo,
            'lostContact' => config('omit.pointage.lost_badge_contact'),
        ])->setPaper(self::CARD_SIZE, 'portrait');
    }

    private function photo(?string $path): ?string
    {
        if ($path === null || ! Storage::exists($path)) {
            return null;
        }

        return 'data:'.(Storage::mimeType($path) ?: 'image/jpeg').';base64,'.base64_encode(Storage::get($path));
    }
}
