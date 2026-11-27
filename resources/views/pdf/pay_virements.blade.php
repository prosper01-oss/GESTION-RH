@extends('pdf.layout')
@php
    $months = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
    $title  = 'État des virements — ' . $months[$period->month - 1] . ' ' . $period->year;
    $n = fn($v) => number_format((float)($v ?? 0), 0, ',', ' ');
    $modeLabels = ['virement' => 'Virement bancaire', 'mobile_money' => 'Mobile Money', 'especes' => 'Espèces'];
@endphp
@section('content')
<h1>État des paiements</h1>
<p class="reference">{{ $months[$period->month - 1] }} {{ $period->year }}</p>

<style>
    table.v { width: 100%; border-collapse: collapse; font-size: 8.5pt; margin-bottom: 20px; }
    table.v th { background: #2c3e50; color: #fff; padding: 4px 5px; font-size: 8pt; }
    table.v th.r { text-align: right; }
    table.v td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
    table.v td.r { text-align: right; }
    table.v tr.total td { background: #1c2b3a; color: #f0c060; font-weight: bold; }
    h2 { font-size: 11pt; margin: 20px 0 6px; }
</style>

@foreach ($byMode as $mode => $payslips)
<h2>{{ $modeLabels[$mode] ?? $mode }}</h2>
<table class="v">
    <thead>
        <tr>
            <th>Matricule</th>
            <th>Nom &amp; Prénoms</th>
            @if ($mode === 'virement')
            <th>Banque</th>
            <th>N° Compte</th>
            @elseif ($mode === 'mobile_money')
            <th colspan="2">N° Mobile Money</th>
            @else
            <th colspan="2">Mode</th>
            @endif
            <th class="r">Net à payer (Ar)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($payslips as $ps)
        <tr>
            <td>{{ $ps->employee?->matricule }}</td>
            <td>{{ $ps->employee?->prenom }} {{ $ps->employee?->nom }}</td>
            @if ($mode === 'virement')
            <td>{{ $ps->employee?->payDossier?->bank_name ?? '—' }}</td>
            <td>{{ $ps->employee?->payDossier?->bank_account ?? '—' }}</td>
            @elseif ($mode === 'mobile_money')
            <td colspan="2">{{ $ps->employee?->payDossier?->mobile_money_number ?? '—' }}</td>
            @else
            <td colspan="2">Espèces</td>
            @endif
            <td class="r">{{ $n($ps->net_a_payer) }}</td>
        </tr>
        @endforeach
        <tr class="total">
            <td colspan="4">Sous-total {{ $modeLabels[$mode] ?? $mode }} ({{ count($payslips) }} agents)</td>
            <td class="r">{{ $n($payslips->sum(fn($p) => (float)$p->net_a_payer)) }}</td>
        </tr>
    </tbody>
</table>
@endforeach

<table class="v">
    <tbody>
        <tr class="total">
            <td colspan="4">TOTAL GÉNÉRAL À PAYER ({{ $totals['count'] }} agents)</td>
            <td class="r">{{ $n($totals['net_a_payer']) }}</td>
        </tr>
    </tbody>
</table>
@endsection
