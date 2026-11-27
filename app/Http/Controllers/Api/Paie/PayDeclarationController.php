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

class PayDeclarationController extends Controller
{
    private const TYPES = ['cnaps', 'ostie', 'irsa'];

    public function export(Request $request, PayPeriod $payPeriod, string $type): Response|StreamedResponse
    {
        Gate::authorize(PermissionName::ManagePayroll->value);
        abort_unless(in_array($type, self::TYPES, true), 404, 'Type de déclaration inconnu.');

        $format = $request->validate(['format' => ['required', 'in:pdf,csv']])['format'];

        $payslips = $payPeriod->payslips()
            ->with(['employee.payDossier', 'employee:id,matricule,nom,prenom,numero_cnasp,department_id'])
            ->get()
            ->sortBy(fn ($ps) => $ps->employee?->nom ?? '');

        $totals = [
            'cnaps_employee' => $payslips->sum(fn ($p) => (float) $p->cnaps_employee),
            'cnaps_employer' => $payslips->sum(fn ($p) => (float) $p->cnaps_employer),
            'ostie_employee' => $payslips->sum(fn ($p) => (float) $p->ostie_employee),
            'ostie_employer' => $payslips->sum(fn ($p) => (float) $p->ostie_employer),
            'irsa' => $payslips->sum(fn ($p) => (float) $p->irsa),
        ];

        if ($format === 'csv') {
            return $this->csv($payPeriod, $payslips, $type);
        }

        $filename = sprintf('declaration-%s-%04d-%02d.pdf', $type, $payPeriod->year, $payPeriod->month);

        return Pdf::loadView('pdf.pay_declaration', [
            'period' => $payPeriod,
            'type' => $type,
            'rows' => $payslips,
            'totals' => $totals,
        ])
            ->setPaper('a4', 'landscape')
            ->download($filename);
    }

    private function csv(PayPeriod $payPeriod, $payslips, string $type): StreamedResponse
    {
        $filename = sprintf('declaration-%s-%04d-%02d.csv', $type, $payPeriod->year, $payPeriod->month);

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        return response()->stream(function () use ($payslips, $type): void {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF).chr(0xBB).chr(0xBF));

            if ($type === 'cnaps') {
                fputcsv($out, ['Matricule', 'Nom', 'Prénoms', 'N° CNaPS', 'Sal. base', 'Base plafonnée', 'Part salariale 2%', 'Part patronale 13%', 'Total'], ';');
                foreach ($payslips as $ps) {
                    fputcsv($out, [
                        $ps->employee?->matricule, $ps->employee?->nom, $ps->employee?->prenom,
                        $ps->employee?->numero_cnasp ?? '',
                        (int) $ps->salaire_de_base, (int) $ps->base_cnaps,
                        (int) $ps->cnaps_employee, (int) $ps->cnaps_employer,
                        (int) ($ps->cnaps_employee + $ps->cnaps_employer),
                    ], ';');
                }
            } elseif ($type === 'ostie') {
                fputcsv($out, ['Matricule', 'Nom', 'Prénoms', 'N° OSTIE', 'Base plafonnée', 'Part salariale 1%', 'Part patronale 5%', 'Total'], ';');
                foreach ($payslips as $ps) {
                    fputcsv($out, [
                        $ps->employee?->matricule, $ps->employee?->nom, $ps->employee?->prenom,
                        $ps->employee?->payDossier?->numero_ostie ?? '',
                        (int) $ps->base_cnaps,
                        (int) $ps->ostie_employee, (int) $ps->ostie_employer,
                        (int) ($ps->ostie_employee + $ps->ostie_employer),
                    ], ';');
                }
            } else {
                fputcsv($out, ['Matricule', 'Nom', 'Prénoms', 'NIF', 'Pers. à charge', 'Base IRSA', 'IRSA à verser'], ';');
                foreach ($payslips as $ps) {
                    fputcsv($out, [
                        $ps->employee?->matricule, $ps->employee?->nom, $ps->employee?->prenom,
                        $ps->employee?->payDossier?->nif ?? '',
                        $ps->nb_personnes_charge,
                        (int) $ps->base_irsa, (int) $ps->irsa,
                    ], ';');
                }
            }

            fclose($out);
        }, 200, $headers);
    }
}
