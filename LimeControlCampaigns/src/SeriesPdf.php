<?php
// SPDX-License-Identifier: GPL-2.0-or-later

/** Render the permission-filtered series. LimeSurvey supplies TCPDF and its Unicode fonts. */
final class LccSeriesPdf
{
    private const LEFT = 14;
    private const WIDTH = 182;
    private const BOTTOM = 278;
    private const COLUMNS = [14, 58, 38, 45, 27];

    public static function render(array $campaign, array $series, $lang, callable $t)
    {
        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8');
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(self::LEFT, 13, self::LEFT);
        $pdf->SetAutoPageBreak(false);
        $pdf->SetCreator('LimeControl Campaigns');
        $pdf->SetAuthor('LimeControl Campaigns');
        $campaignName = self::singleLine($campaign['name']);
        $pdf->SetTitle($t('series_title') . ' · ' . $campaignName);
        $pdf->setLanguageArray(['a_meta_language' => $lang]);
        $pdf->setCellHeightRatio(1.22);
        $pdf->setCellPaddings(1.6, 1.0, 1.6, 1.0);

        $headers = array_map($t, ['series_year', 'series_edition', 'series_value', 'series_delta', 'series_previous_year']);
        $section = '';
        $y = self::startPage($pdf, $campaignName, $t('series_title'));
        foreach ($series['rows'] as $row) {
            $next = $row['stage'] . '/' . $row['metric'];
            $cells = [
                $row['year'] === null ? '—' : (string) $row['year'],
                self::singleLine($row['name']) . ($row['indicator'] === '' ? '' : "\n" . self::singleLine($row['indicator'])),
                self::reading($row['value'], $row['state'], $row['unit'], $lang, $t, false),
                self::reading($row['delta'], $row['delta_state'], $row['unit'], $lang, $t, true),
                $row['previous_year'] === null ? '—' : (string) $row['previous_year'],
            ];
            $pdf->SetFont('dejavusans', '', 9);
            $height = self::rowHeight($pdf, $cells);
            $pdf->SetFont('dejavusans', 'B', 8);
            $headingHeight = self::rowHeight($pdf, $headers);
            $title = LccSeriesLabels::stage($row['stage'], $t) . ' · ' . LccSeriesLabels::metric($row['metric'], $t);
            $pdf->SetFont('dejavusans', 'B', 11);
            $titleHeight = $pdf->getStringHeight(self::WIDTH, $title, true);
            $sectionHeight = 4 + $titleHeight + $headingHeight;
            if ($y + ($section === $next ? 0 : $sectionHeight) + $height > self::BOTTOM) {
                $y = self::startPage($pdf, $campaignName, $t('series_title'));
                $section = '';
            }
            if ($section !== $next) {
                $y += 4;
                $pdf->SetFont('dejavusans', 'B', 11);
                $pdf->SetTextColor(25, 65, 61);
                $pdf->MultiCell(self::WIDTH, $titleHeight, $title, 0, 'L', false, 1, self::LEFT, $y);
                $y += $titleHeight;
                $pdf->SetFont('dejavusans', 'B', 8);
                $pdf->SetFillColor(231, 240, 237);
                self::drawRow($pdf, $headers, $y, $headingHeight, true);
                $y += $headingHeight;
                $section = $next;
            }
            $pdf->SetFont('dejavusans', '', 9);
            $pdf->SetTextColor(30, 43, 47);
            self::drawRow($pdf, $cells, $y, $height, false);
            $y += $height;
            $pdf->SetDrawColor(210, 220, 218);
            $pdf->Line(self::LEFT, $y, self::LEFT + self::WIDTH, $y);
        }

        $pages = $pdf->getNumPages();
        for ($page = 1; $page <= $pages; ++$page) {
            $pdf->setPage($page);
            $pdf->SetFont('dejavusans', '', 8);
            $pdf->SetTextColor(71, 84, 88);
            $pdf->SetXY(self::LEFT, 282);
            $pdf->Cell(self::WIDTH, 5, $page . ' / ' . $pages, 0, 0, 'R');
        }
        return $pdf->Output('', 'S');
    }

    private static function startPage($pdf, $campaignName, $title)
    {
        $pdf->AddPage();
        $pdf->SetTextColor(38, 91, 82);
        $pdf->SetFont('dejavusans', 'B', 9);
        $pdf->Cell(self::WIDTH, 5, 'LimeControl Campaigns', 0, 1);
        $pdf->SetTextColor(25, 44, 48);
        $pdf->SetFont('dejavusans', 'B', 16);
        $pdf->MultiCell(self::WIDTH, 0, $title, 0, 'L');
        $pdf->SetFont('dejavusans', '', 10);
        $pdf->MultiCell(self::WIDTH, 0, $campaignName, 0, 'L');
        return $pdf->GetY();
    }

    // Edition names and indicator labels are single-line fields in the planner.
    private static function singleLine($text)
    {
        return preg_replace('/\s+/u', ' ', trim($text));
    }

    private static function reading($value, $state, $unit, $lang, $t, $delta)
    {
        $text = LccSeriesLabels::value($value, $unit, $lang, $t, $delta);
        return $state === 'ok' ? $text : $text . "\n" . LccSeriesLabels::state($state, $t);
    }

    private static function rowHeight($pdf, array $cells)
    {
        $height = 0;
        foreach ($cells as $i => $text) {
            $height = max($height, $pdf->getStringHeight(self::COLUMNS[$i], $text, true));
        }
        return $height;
    }

    private static function drawRow($pdf, array $cells, $y, $height, $fill)
    {
        $x = self::LEFT;
        foreach ($cells as $i => $text) {
            $width = self::COLUMNS[$i];
            $pdf->MultiCell($width, $height, $text, 0, 'L', $fill, 0, $x, $y);
            $x += $width;
        }
    }
}
