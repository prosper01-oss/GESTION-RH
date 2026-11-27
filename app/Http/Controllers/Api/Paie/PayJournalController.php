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

class PayJournalController extends Controller
{
    public function export(Request $request, PayPeriod $payPeriod): Response|StreamedResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);

        $format = $request->validate(['format' => ['required', 'in:pdf,csv']])['format'];

        $payslips = $payPeriod->payslips()
            ->with(['employee.department:id,name'])
            ->get()
            ->sortBy([
                fn ($a, $b) => strcmp($a->employee?->department?->name ?? '', $b->employee?->department?->name ?? ''),
                fn ($a, $b) => strcmp($a->employee?->nom ?? '', $b->employee?->nom ?? ''),
            ])
            ->values();

        $byDept = $payslips->groupBy(fn ($ps) => $ps->employee?->department?->name ?? 'Sans service');

        $totals = [
            'count' => $payslips->count(),
            'brut_total' => $payslips->sum(fn ($p) => (float) $p->brut_total),
            'cnaps_employee' => $payslips->sum(fn ($p) => (float) $p->cnaps_employee),
            'ostie_employee' => $payslips->sum(fn ($p) => (float) $p->ostie_employee),
            'irsa' => $payslips->sum(fn ($p) => (float) $p->irsa),
            'total_retenues' => $payslips->sum(fn ($p) => (float) $p->total_retenues),
            'net_a_payer' => $payslips->sum(fn ($p) => (float) $p->net_a_payer),
            'cout_employeur' => $payslips->sum(fn ($p) => (float) $p->cout_employeur),
        ];

        if ($format === 'csv') {
            return $this->csv($payPeriod, $payslips);
        }

        $filename = sprintf('journal-paie-%04d-%02d.pdf', $payPeriod->year, $payPeriod->month);

        return Pdf::loadView('pdf.pay_journal', ['period' => $payPeriod, 'byDept' => $byDept, 'totals' => $totals])
            ->setPaper('a4', 'landscape')
            ->download($filename);
    }

    private function csv(PayPeriod $payPeriod, $payslips): StreamedResponse
    {
        $filename = sprintf('journal-paie-%04d-%02d.csv', $payPeriod->year, $payPeriod->month);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($payslips): void {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF)); // BOM UTF-8
            fputcsv($out, ['Matricule', 'Nom', 'Prénoms', 'Service', 'Salaire base', 'Brut total', 'CNaPS sal.', 'OSTIE sal.', 'IRSA', 'Total retenues', 'Net à payer', 'Coût employeur'], ';');
            foreach ($payslips as $ps) {
                fputcsv($out, [
                    $ps->employee?->matricule,
                    $ps->employee?->nom,
                    $ps->employee?->prenom,
                    $ps->employee?->department?->name ?? '',
                    (int) $ps->salaire_de_base,
                    (int) $ps->brut_total,
                    (int) $ps->cnaps_employee,
                    (int) $ps->ostie_employee,
                    (int) $ps->irsa,
                    (int) $ps->total_retenues,
                    (int) $ps->net_a_payer,
                    (int) $ps->cout_employeur,
                ], ';');
            }
            fclose($out);
        }, 200, $headers);
    }
}
