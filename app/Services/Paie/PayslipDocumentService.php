<?php

namespace App\Services\Paie;

use App\Models\Payslip;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;

class PayslipDocumentService
{
    public function download(Payslip $payslip): Response
    {
        $payslip->load([
            'employee.department:id,name',
            'employee.payDossier',
            'period:id,year,month',
            'lines',
        ]);

        $filename = sprintf(
            'bulletin-%s-%s.pdf',
            $payslip->period->label(),
            $payslip->employee->matricule
        );

        return Pdf::loadView('pdf.payslip', ['payslip' => $payslip])
            ->setPaper('a4')
            ->download($filename);
    }
}
