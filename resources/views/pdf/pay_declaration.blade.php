@extends('pdf.layout')
@php
    $months = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
    $typeLabels = ['cnaps' => 'CNaPS', 'ostie' => 'OSTIE', 'irsa' => 'IRSA (État)'];
    $title = 'Déclaration ' . ($typeLabels[$type] ?? $type) . ' — ' . $months[$period->month - 1] . ' ' . $period->year;
    $n = fn($v) => number_format((float)($v ?? 0), 0, ',', ' ');
@endphp
@section('content')
<h1>Déclaration {{ $typeLabels[$type] ?? $type }}</h1>
<p class="reference">{{ $months[$period->month - 1] }} {{ $period->year }}</p>

<style>
    table.d { width: 100%; border-collapse: collapse; font-size: 8pt; margin-bottom: 16px; }
    table.d th { background: #2c3e50; color: #fff; padding: 4px 5px; font-size: 7.5pt; }
    table.d th.r { text-align: right; }
    table.d td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
    table.d td.r { text-align: right; }
    table.d tr.total td { background: #1c2b3a; color: #f0c060; font-weight: bold; }
</style>

@if ($type === 'cnaps')
<table class="d">
    <thead>
        <tr>
            <th>Matricule</th>
            <th>Nom &amp; Prénoms</th>
            <th>N° CNaPS</th>
            <th class="r">Sal. base (Ar)</th>
            <th class="r">Base plafonnée</th>
            <th class="r">Part salariale 2 %</th>
            <th class="r">Part patronale 13 %</th>
            <th class="r">Total (Ar)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $ps)
        <tr>
            <td>{{ $ps->employee?->matricule }}</td>
            <td>{{ $ps->employee?->prenom }} {{ $ps->employee?->nom }}</td>
            <td>{{ $ps->employee?->numero_cnasp ?? '—' }}</td>
            <td class="r">{{ $n($ps->salaire_de_base) }}</td>
            <td class="r">{{ $n($ps->base_cnaps) }}</td>
            <td class="r">{{ $n($ps->cnaps_employee) }}</td>
            <td class="r">{{ $n($ps->cnaps_employer) }}</td>
            <td class="r">{{ $n($ps->cnaps_employee + $ps->cnaps_employer) }}</td>
        </tr>
        @endforeach
        <tr class="total">
            <td colspan="4">TOTAL ({{ count($rows) }} agents)</td>
            <td class="r">{{ $n(array_sum(array_map(fn($p) => (float)$p->base_cnaps, $rows->all()))) }}</td>
            <td class="r">{{ $n($totals['cnaps_employee']) }}</td>
            <td class="r">{{ $n($totals['cnaps_employer']) }}</td>
            <td class="r">{{ $n($totals['cnaps_employee'] + $totals['cnaps_employer']) }}</td>
        </tr>
    </tbody>
</table>
@endif

@if ($type === 'ostie')
<table class="d">
    <thead>
        <tr>
            <th>Matricule</th>
            <th>Nom &amp; Prénoms</th>
            <th>N° OSTIE</th>
            <th class="r">Base plafonnée</th>
            <th class="r">Part salariale 1 %</th>
            <th class="r">Part patronale 5 %</th>
            <th class="r">Total (Ar)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $ps)
        <tr>
            <td>{{ $ps->employee?->matricule }}</td>
            <td>{{ $ps->employee?->prenom }} {{ $ps->employee?->nom }}</td>
            <td>{{ $ps->employee?->payDossier?->numero_ostie ?? '—' }}</td>
            <td class="r">{{ $n($ps->base_cnaps) }}</td>
            <td class="r">{{ $n($ps->ostie_employee) }}</td>
            <td class="r">{{ $n($ps->ostie_employer) }}</td>
            <td class="r">{{ $n($ps->ostie_employee + $ps->ostie_employer) }}</td>
        </tr>
        @endforeach
        <tr class="total">
            <td colspan="3">TOTAL ({{ count($rows) }} agents)</td>
            <td class="r">{{ $n(array_sum(array_map(fn($p) => (float)$p->base_cnaps, $rows->all()))) }}</td>
            <td class="r">{{ $n($totals['ostie_employee']) }}</td>
            <td class="r">{{ $n($totals['ostie_employer']) }}</td>
            <td class="r">{{ $n($totals['ostie_employee'] + $totals['ostie_employer']) }}</td>
        </tr>
    </tbody>
</table>
@endif

@if ($type === 'irsa')
<table class="d">
    <thead>
        <tr>
            <th>Matricule</th>
            <th>Nom &amp; Prénoms</th>
            <th>NIF</th>
            <th class="r">Pers. à charge</th>
            <th class="r">Base IRSA (Ar)</th>
            <th class="r">IRSA à verser (Ar)</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $ps)
        <tr>
            <td>{{ $ps->employee?->matricule }}</td>
            <td>{{ $ps->employee?->prenom }} {{ $ps->employee?->nom }}</td>
            <td>{{ $ps->employee?->payDossier?->nif ?? '—' }}</td>
            <td class="r">{{ $ps->nb_personnes_charge }}</td>
            <td class="r">{{ $n($ps->base_irsa) }}</td>
            <td class="r">{{ $n($ps->irsa) }}</td>
        </tr>
        @endforeach
        <tr class="total">
            <td colspan="4">TOTAL IRSA à reverser à la DGI</td>
            <td class="r">{{ $n(array_sum(array_map(fn($p) => (float)$p->base_irsa, $rows->all()))) }}</td>
            <td class="r">{{ $n($totals['irsa']) }}</td>
        </tr>
    </tbody>
</table>
@endif

<p style="font-size: 8.5pt; color: #555; margin-top: 10px;">
    Déclaration établie par le Responsable Paie — À déposer dans les délais légaux.
</p>
@endsection
