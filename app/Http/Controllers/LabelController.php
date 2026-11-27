<?php

namespace App\Http\Controllers;

use App\Integrations\BlanccoReports;
use App\Integrations\ReportSummary;
use App\Integrations\ZebraLabel;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LabelController extends Controller
{
    public function index(): View
    {
        return view('labels.index');
    }

    public function store(Request $request, BlanccoReports $cloud, ReportSummary $summary, ZebraLabel $label): JsonResponse
    {
        $data = $request->validate(['serial' => ['required', 'string', 'max:100', 'regex:/^[\x20-\x7E]+$/D']]);
        $headers = ['Cache-Control' => 'no-store'];

        try {
            $report = $summary->latest($cloud->forSerial($data['serial']));
        } catch (\Throwable) {
            return response()->json(['message' => 'Nie udało się pobrać raportu z Blancco. Nie wysłano etykiety.'], 503, $headers);
        }

        if (! $report) {
            return response()->json(['message' => 'Nie znaleziono raportu dla tego serialu. Nie wysłano etykiety.'], 422, $headers);
        }

        $key = collect($summary->sections($report))->filter(fn ($rows, $title) => str_starts_with($title, 'Instalacja Reimage '))->pluck('Klucz produktu')->filter()->last();
        if (! is_string($key) || ! preg_match('/^[A-Z0-9]{5}(?:-[A-Z0-9]{5}){4}$/iD', $key)) {
            return response()->json(['message' => 'Najnowszy raport nie zawiera poprawnego klucza produktu. Nie wysłano etykiety.'], 422, $headers);
        }

        return response()->json(['serial' => $data['serial'], 'zpl' => $label->render($data['serial'], $key)], 200, $headers);
    }
}
