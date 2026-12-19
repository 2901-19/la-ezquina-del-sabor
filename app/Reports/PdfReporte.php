<?php

namespace App\Reports;

use App\Models\Configuracion;
use FPDF;

class PdfReporte extends FPDF
{
    public function __construct(
        private readonly string $titulo,
        private readonly array $cabeceras,
        private readonly array $filas,
    ) {
        parent::__construct('P', 'mm', 'A4');
        $this->SetAutoPageBreak(true, 15);
    }

    public function Header(): void
    {
        $this->SetFont('Arial', 'B', 14);
        $this->Cell(0, 8, $this->txt($this->titulo), 0, 1, 'C');
        $this->SetFont('Arial', '', 8);
        $this->Cell(0, 5, $this->txt(Configuracion::datosNegocio()['nombre'].' · Generado el '.now()->format('d/m/Y H:i')), 0, 1, 'C');
        $this->Ln(2);
    }

    public function Footer(): void
    {
        $this->SetY(-12);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(0, 6, $this->txt('Página '.$this->PageNo().' de {nb}'), 0, 0, 'C');
    }

    public function generar(): string
    {
        $this->AliasNbPages();
        $this->AddPage();
        $this->tabla();
        $this->Ln(4);
        $this->SetFont('Arial', 'I', 8);
        $this->Cell(0, 5, $this->txt(count($this->filas).' registros'), 0, 1, 'R');

        return $this->Output('S');
    }

    private function tabla(): void
    {
        $columnas = count($this->cabeceras);
        $anchoTotal = 190;
        $ancho = $anchoTotal / max(1, $columnas);

        $this->SetFont('Arial', 'B', 8);
        $this->SetFillColor(232, 106, 23);
        $this->SetTextColor(255, 255, 255);

        foreach ($this->cabeceras as $cabecera) {
            $this->Cell($ancho, 7, $this->txt((string) $cabecera), 1, 0, 'C', true);
        }
        $this->Ln();

        $this->SetFont('Arial', '', 8);
        $this->SetTextColor(0, 0, 0);
        $relleno = false;

        foreach ($this->filas as $fila) {
            $this->SetFillColor(245, 245, 245);
            foreach (array_values($fila) as $valor) {
                $this->Cell($ancho, 6, $this->txt((string) $valor), 1, 0, 'L', $relleno);
            }
            $this->Ln();
            $relleno = ! $relleno;

            if ($this->GetY() > 275) {
                $this->AddPage();
            }
        }
    }

    private function txt(string $texto): string
    {
        return (string) iconv('UTF-8', 'ISO-8859-1//TRANSLIT', $texto);
    }
}
