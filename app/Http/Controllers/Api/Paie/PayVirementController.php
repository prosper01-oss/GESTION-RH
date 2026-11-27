<?php

namespace App\Http\Controllers\Api\Paie;

use App\Enums\PermissionName;
use App\Http\Controllers\Controller;
use App\Models\PayPeriod;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PayVirementController extends Controller
{
    public function export(Request $request, PayPeriod $payPeriod): Response|StreamedResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $format = $request->validate(['format' => ['required', 'in:pdf,csv']])['format'];

        $payslips = $payPeriod->payslips()
            ->with(['employee.payDossier', 'employee:id,matricule,nom,prenom,department_id'])
            ->get()
            ->sortBy(fn ($ps) => $ps->employee?->nom ?? '');

        $byMode = $payslips->groupBy(fn ($ps) => $ps->employee?->payDossier?->payment_mode?->value ?? 'especes');

        $totals = [
            'count' => $payslips->count(),
            'net_a_payer' => $payslips->sum(fn ($p) => (float) $p->net_a_payer),
        ];

        if ($format === 'csv') {
            return $this->csv($payPeriod, $payslips);
        }

        $filename = sprintf('virements-%04d-%02d.pdf', $payPeriod->year, $payPeriod->month);

        return Pdf::loadView('pdf.pay_virements', [
            'period' => $payPeriod,
            'byMode' => $byMode,
            'totals' => $totals,
        ])
            ->setPaper('a4')
            ->download($filename);
    }

    private function csv(PayPeriod $payPeriod, $payslips): StreamedResponse
    {
        $filename = sprintf('virements-%04d-%02d.csv', $payPeriod->year, $payPeriod->month);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($payslips): void {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($out, ['Matricule', 'Nom', 'Prénoms', 'Mode paiement', 'Banque', 'N° Compte', 'N° Mobile', 'Net à payer'], ';');
            foreach ($payslips as $ps) {
                $dos = $ps->employee?->payDossier;
                fputcsv($out, [
                    $ps->employee?->matricule,
                    $ps->employee?->nom,
                    $ps->employee?->prenom,
                    $dos?->payment_mode?->value ?? 'especes',
                    $dos?->bank_name ?? '',
                    $dos?->bank_account ?? '',
                    $dos?->mobile_money_number ?? '',
                    (int) $ps->net_a_payer,
                ], ';');
            }
            fclose($out);
        }, 200, $headers);
    }
}
