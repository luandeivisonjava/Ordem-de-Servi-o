<?php

namespace App\Services\Reports;

use setasign\Fpdi\Fpdi;

class PdfAssembler extends Fpdi
{
    public function stampHeader(string $title): void
    {
        $this->SetXY(8.5, 2);
        $this->SetFont('Helvetica', '', 7.5);
        $this->SetTextColor(30, 50, 80);
        $this->Cell(0, 3.5, mb_convert_encoding('Controle de Serviços | '.$title, 'Windows-1252', 'UTF-8'));
    }

    public function Footer()
    {
        $this->SetY(-10);
        $this->SetFont('Helvetica', '', 8);
        $this->SetTextColor(75, 85, 100);
        $this->Cell(0, 5, mb_convert_encoding('Controle de Serviços - Página '.$this->PageNo().' de {nb}', 'Windows-1252', 'UTF-8'));
    }
}
