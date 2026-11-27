@extends('pdf.layout')
@php
    $months = ['Janvier','Février','Mars','Avril','Mai','Juin','Juillet','Août','Septembre','Octobre','Novembre','Décembre'];
    $title  = 'Journal de paie — ' . $months[$period->month - 1] . ' ' . $period->year;
    $n = fn($v) => number_format((float)($v ?? 0), 0, ',', ' ');
@endphp
@section('content')
<h1>Journal de paie</h1>
<p class="reference">{{ $months[$period->month - 1] }} {{ $period->year }}</p>

<style>
    table.j { width: 100%; border-collapse: collapse; font-size: 8pt; margin-bottom: 16px; }
    table.j th { background: #2c3e50; color: #fff; padding: 4px 5px; font-size: 7.5pt; }
    table.j th.r { text-align: right; }
    table.j td { padding: 3px 5px; border-bottom: 1px solid #e5e7eb; }
    table.j td.r { text-align: right; }
    table.j tr.dept td { background: #dbe4ee; font-weight: bold; font-size: 8pt; }
    table.j tr.subtotal td { background: #eef2f7; font-weight: bold; border-top: 1px solid #9ca3af; }
    table.j tr.grand td { background: #1c2b3a; color: #f0c060; font-weight: bold; border-top: 2px solid #9ca3af; }
</style>

<table class="j">
    <thead>
        <tr>
            <th>Matricule</th>
            <th>Nom &amp; Prénoms</th>
            <th>Service</th>
            <th class="r">Salaire base</th>
            <th class="r">Brut total</th>
            <th class="r">CNaPS sal.</th>
            <th class="r">OSTIE sal.</th>
            <th class="r">IRSA</th>
            <th class="r">Total reten.</th>
            <th class="r">Net à payer</th>
            <th class="r">Coût emp.</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($byDept as $deptName => $payslips)
        <tr class="dept">
            <td colspan="11">{{ $deptName }}</td>
        </tr>
        @foreach ($payslips as $ps)
        <tr>
            <td>{{ $ps->employee?->matricule }}</td>
            <td>{{ $ps->employee?->prenom }} {{ $ps->employee?->nom }}</td>
            <td>{{ $deptName }}</td>
            <td class="r">{{ $n($ps->salaire_de_base) }}</td>
            <td class="r">{{ $n($ps->brut_total) }}</td>
            <td class="r">{{ $n($ps->cnaps_employee) }}</td>
            <td class="r">{{ $n($ps->ostie_employee) }}</td>
            <td class="r">{{ $n($ps->irsa) }}</td>
            <td class="r">{{ $n($ps->total_retenues) }}</td>
            <td class="r">{{ $n($ps->net_a_payer) }}</td>
            <td class="r">{{ $n($ps->cout_employeur) }}</td>
        </tr>
        @endforeach
        <tr class="subtotal">
            <td colspan="4" class="r">Sous-total {{ $deptName }}</td>
            <td class="r">{{ $n($payslips->sum(fn($p) => (float)$p->brut_total)) }}</td>
            <td class="r">{{ $n($payslips->sum(fn($p) => (float)$p->cnaps_employee)) }}</td>
            <td class="r">{{ $n($payslips->sum(fn($p) => (float)$p->ostie_employee)) }}</td>
            <td class="r">{{ $n($payslips->sum(fn($p) => (float)$p->irsa)) }}</td>
            <td class="r">{{ $n($payslips->sum(fn($p) => (float)$p->total_retenues)) }}</td>
            <td class="r">{{ $n($payslips->sum(fn($p) => (float)$p->net_a_payer)) }}</td>
            <td class="r">{{ $n($payslips->sum(fn($p) => (float)$p->cout_employeur)) }}</td>
        </tr>
        @endforeach
        <tr class="grand">
            <td colspan="4" class="r">TOTAL GÉNÉRAL ({{ $totals['count'] }} agents)</td>
            <td class="r">{{ $n($totals['brut_total']) }}</td>
            <td class="r">{{ $n($totals['cnaps_employee']) }}</td>
            <td class="r">{{ $n($totals['ostie_employee']) }}</td>
            <td class="r">{{ $n($totals['irsa']) }}</td>
            <td class="r">{{ $n($totals['total_retenues']) }}</td>
            <td class="r">{{ $n($totals['net_a_payer']) }}</td>
            <td class="r">{{ $n($totals['cout_employeur']) }}</td>
        </tr>
    </tbody>
</table>
@endsection
