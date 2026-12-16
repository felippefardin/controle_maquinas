<?php
function exportarConferencia(array $titulos, array $registros): void {
    $arquivo = tempnam(sys_get_temp_dir(), 'proger-xlsx-');
    if ($arquivo === false) throw new RuntimeException('Não foi possível preparar a exportação.');
    try {
        $zip = new ZipArchive();
        if ($zip->open($arquivo, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Não foi possível criar a planilha.');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
<Default Extension="xml" ContentType="application/xml"/>
<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
</Types>');
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');
        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
<sheets><sheet name="Conferência" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
</Relationships>');

        $linhas = [];
        foreach ([$titulos, ...$registros] as $indice => $valores) {
            $numero = $indice + 1;
            $celulas = [];
            foreach ($valores as $coluna => $valor) {
                $ref = chr(65 + $coluna) . $numero;
                $texto = htmlspecialchars((string) $valor, ENT_XML1 | ENT_DISALLOWED | ENT_SUBSTITUTE, 'UTF-8');
                $celulas[] = '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $texto . '</t></is></c>';
            }
            $linhas[] = '<row r="' . $numero . '">' . implode('', $celulas) . '</row>';
        }
        $ultimaCelula = 'H' . count($linhas);
        $zip->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0" encoding="UTF-8"?>
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>
<cols><col min="1" max="1" width="12" customWidth="1"/><col min="2" max="8" width="24" customWidth="1"/></cols>
<sheetData>' . implode('', $linhas) . '</sheetData><autoFilter ref="A1:' . $ultimaCelula . '"/></worksheet>');
        if (!$zip->close()) throw new RuntimeException('Não foi possível concluir a planilha.');
        header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
        header('Content-Disposition: attachment; filename="conferencia_inventario.xlsx"');
        readfile($arquivo);
    } finally {
        unlink($arquivo);
    }
}
