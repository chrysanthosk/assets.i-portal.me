<?php

namespace App\Http\Controllers;

use App\Models\RentalPayment;
use App\Support\Tax\CyprusRentalReturn;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Properties > Tax return: section Γ of the Cyprus income tax return, prepared for copying. */
class TaxReturnController extends Controller
{
    public function index(Request $request)
    {
        [$year, $basis] = $this->params($request);

        return view('assets.tax_return', [
            'report' => CyprusRentalReturn::build($year, $basis),
            'years' => $this->years(),
            'codes' => CyprusRentalReturn::CODES,
        ]);
    }

    public function exportCsv(Request $request): StreamedResponse
    {
        [$year, $basis] = $this->params($request);
        $report = CyprusRentalReturn::build($year, $basis);
        $num = fn ($v) => $v === null ? '' : number_format((float) $v, 2, '.', '');
        $text = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($report, $num, $text) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['#', 'Property', '1 Title no.', '2 Code', '3 Completed', '4 Acquired', '5.1 Cost EUR', '5.2 Area m2',
                '6 Tenant ID/TIN', '7 Tenant', '8 Share %', '9 Owned 31.12', '10 Gross rent Cyprus', '11 Gross rent abroad',
                '12 Capital allowances', '13 Interest', 'Check']);
            foreach ($report['rows'] as $i => $r) {
                fputcsv($out, [$i + 1, $text($r['asset']), $text($r['c1_title']), $r['c2_code'], $r['c3_completed'], $r['c4_acquired'],
                    $num($r['c5_cost']), $r['c5_area'], $text($r['c6_tenant_id']), $text($r['c7_tenant']), $r['c8_share'], $r['c9_owned'],
                    $num($r['c10_gross']), '', $num($r['c12_allowance']), $num($r['c13_interest']), $text(implode(' | ', $r['warnings']))]);
            }
            fputcsv($out, ['', 'TOTAL', '', '', '', '', '', '', '', '', '', '', $num($report['totals']['c10_gross']), '',
                $num($report['totals']['c12_allowance']), $num($report['totals']['c13_interest']), '']);
            fclose($out);
        }, "tax-return-rents-{$report['year']}-{$report['basis']}.csv", ['Content-Type' => 'text/csv']);
    }

    /** @return array{0:int, 1:string} */
    private function params(Request $request): array
    {
        // Returns are filed for the year that has just ended
        $year = $request->integer('year') ?: (int) now()->year - 1;
        $basis = $request->query('basis') === CyprusRentalReturn::BASIS_RECEIVED
            ? CyprusRentalReturn::BASIS_RECEIVED : CyprusRentalReturn::BASIS_DUE;

        return [max(2000, min($year, (int) now()->year)), $basis];
    }

    /** @return array<int, int> */
    private function years(): array
    {
        $first = (int) (RentalPayment::query()->min('due_date') ? substr((string) RentalPayment::query()->min('due_date'), 0, 4) : now()->year);

        return range((int) now()->year, max(2000, min($first, (int) now()->year - 1)));
    }
}
