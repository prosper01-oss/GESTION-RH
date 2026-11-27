@extends('pdf.layout')
@php
    $months = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
    $emp  = $payslip->employee;
    $dos  = $emp->payDossier;
    $per  = $payslip->period;
    $gains    = $payslip->lines->where('type', 'gain')->sortBy('display_order');
    $retenues = $payslip->lines->where('type', 'retenue')->sortBy('display_order');
    $title = 'Bulletin de paie — ' . $months[$per->month - 1] . ' ' . $per->year;
    $n = fn($v) => number_format((float)($v ?? 0), 0, ',', ' ');
@endphp
@section('content')
<h1>Bulletin de paie</h1>
<p class="reference">{{ $months[$per->month - 1] }} {{ $per->year }}</p>

<style>
    .info-grid { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
    .info-grid td { padding: 3px 6px; font-size: 9.5pt; }
    .info-grid .lbl { font-weight: bold; width: 30%; }
    .info-grid tr:nth-child(even) td { background: #f5f5f5; }
    table.slip { width: 100%; border-collapse: collapse; margin-bottom: 16px; font-size: 9.5pt; }
    table.slip th { background: #2c3e50; color: #fff; padding: 4px 6px; text-align: left; font-size: 8.5pt; }
    table.slip th.r { text-align: right; }
    table.slip td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; }
    table.slip td.r { text-align: right; }
    table.slip tr.total td { background: #f0f4f8; font-weight: bold; }
    .net-box { width: 100%; border-collapse: collapse; margin: 16px 0; }
    .net-box td { padding: 10px 14px; background: #1c2b3a; color: #f0c060; font-weight: bold; }
    .net-box .amount { text-align: right; font-size: 15pt; }
    .charges { width: 100%; border-collapse: collapse; font-size: 9pt; }
    .charges th { background: #e8eef3; padding: 4px 6px; text-align: left; font-size: 8.5pt; }
    .charges th.r { text-align: right; }
    .charges td { padding: 4px 6px; border-bottom: 1px solid #e5e7eb; }
    .charges td.r { text-align: right; }
</style>

<table class="info-grid">
    <tr>
        <td class="lbl">Employé</td>
        <td>{{ $emp->prenom }} {{ $emp->nom }}</td>
        <td class="lbl">Matricule</td>
        <td>{{ $emp->matricule }}</td>
    </tr>
    <tr>
        <td class="lbl">Service</td>
        <td>{{ $emp->department?->name ?? '—' }}</td>
        <td class="lbl">Poste</td>
        <td>{{ $emp->position ?? '—' }}</td>
    </tr>
    <tr>
        <td class="lbl">NIF</td>
        <td>{{ $dos?->nif ?? '—' }}</td>
        <td class="lbl">N° CNaPS</td>
        <td>{{ $emp->numero_cnasp ?? '—' }}</td>
    </tr>
    <tr>
        <td class="lbl">Personnes à charge</td>
        <td>{{ $payslip->nb_personnes_charge }}</td>
        <td class="lbl">Jours travaillés</td>
        <td>{{ $payslip->nb_jours_travailles }}</td>
    </tr>
</table>

<table class="slip">
    <thead>
        <tr>
            <th>Rubrique</th>
            <th class="r">Base (Ar)</th>
            <th class="r">Taux</th>
            <th class="r">Montant (Ar)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($gains as $line)
        <tr>
            <td>{{ $line->label }}</td>
            <td class="r">{{ $line->base ? $n($line->base) : '—' }}</td>
            <td class="r">{{ $line->rate ? number_format((float)$line->rate * 100, 0).' %' : '—' }}</td>
            <td class="r">{{ $n($line->amount) }}</td>
        </tr>
        @endforeach
        <tr class="total">
            <td colspan="3">Total gains (brut)</td>
            <td class="r">{{ $n($payslip->brut_total) }}</td>
        </tr>
    </tbody>
</table>

<table class="slip">
    <thead>
        <tr>
            <th>Retenues</th>
            <th class="r">Base (Ar)</th>
            <th class="r">Taux</th>
            <th class="r">Montant (Ar)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($retenues as $line)
        <tr>
            <td>{{ $line->label }}</td>
            <td class="r">{{ $line->base ? $n($line->base) : '—' }}</td>
            <td class="r">{{ $line->rate ? number_format((float)$line->rate * 100, 0).' %' : '—' }}</td>
            <td class="r">{{ $n($line->amount) }}</td>
        </tr>
        @endforeach
        <tr class="total">
            <td colspan="3">Total retenues</td>
            <td class="r">{{ $n($payslip->total_retenues) }}</td>
        </tr>
    </tbody>
</table>

<table class="net-box">
    <tr>
        <td>NET À PAYER</td>
        <td class="amount">{{ $n($payslip->net_a_payer) }} Ar</td>
    </tr>
</table>

<table class="charges">
    <thead>
        <tr>
            <th>Charges patronales</th>
            <th class="r">CNaPS (13 %)</th>
            <th class="r">OSTIE (5 %)</th>
            <th class="r">Total charges</th>
            <th class="r">Coût employeur</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td>{{ $emp->prenom }} {{ $emp->nom }}</td>
            <td class="r">{{ $n($payslip->cnaps_employer) }}</td>
            <td class="r">{{ $n($payslip->ostie_employer) }}</td>
            <td class="r">{{ $n($payslip->cnaps_employer + $payslip->ostie_employer) }}</td>
            <td class="r">{{ $n($payslip->cout_employeur) }}</td>
        </tr>
    </tbody>
</table>

<table class="signatures" style="margin-top: 40px;">
    <tr>
        <td>
            <div>L'Employé</div>
            <div class="line">Signature et date</div>
        </td>
        <td>
            <div>Le Responsable Paie</div>
            <div class="line">Signature et date</div>
        </td>
        <td>
            <div>Le Directeur Général</div>
            <div class="line">Signature et date</div>
        </td>
    </tr>
</table>
@endsection
