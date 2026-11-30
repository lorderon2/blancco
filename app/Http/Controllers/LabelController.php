<?php

namespace App\Http\Controllers;

use App\Integrations\BlanccoReports;
use App\Integrations\ReportSummary;
use App\Integrations\ZebraLabel;
use Carbon\CarbonImmutable;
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
        $data = $request->validate(['serial' => ['required', 'string', 'max:100', 'regex:/^[\x20-\x7E]+$/D'], 'today_only' => ['sometimes', 'boolean']]);
        $headers = ['Cache-Control' => 'no-store'];

        try {
            $reports = $cloud->forSerial($data['serial']);
        } catch (\Throwable) {
            return response()->json(['message' => 'Nie udało się pobrać raportu z Blancco. Nie wysłano etykiety.'], 503, $headers);
        }

        if (! $reports) {
            return response()->json(['message' => 'Nie znaleziono raportu dla tego serialu. Nie wysłano etykiety.'], 422, $headers);
        }

        $installation = $summary->installationForLabel($reports);
        $key = $installation['key'] ?? null;
        if (! is_string($key) || ! preg_match('/^[A-Z0-9]{5}(?:-[A-Z0-9]{5}){4}$/iD', $key)) {
            return response()->json(['message' => 'Nie znaleziono poprawnego klucza produktu w ostatniej udanej instalacji. Nie wysłano etykiety.'], 422, $headers);
        }

        if ($data['today_only'] ?? true) {
            $completedAt = isset($installation['completed_at']) ? CarbonImmutable::createFromTimestamp($installation['completed_at'])->setTimezone('Europe/Warsaw') : null;
            if (! $completedAt || ! $completedAt->isSameDay(CarbonImmutable::now('Europe/Warsaw'))) {
                $date = $completedAt ? $completedAt->format('d.m.Y H:i') : 'brak potwierdzonej daty zakończenia';

                return response()->json(['message' => "Brak udanej instalacji z dzisiaj. Ostatnia udana instalacja: {$date}. Nie wysłano etykiety. Aby wydrukować starszą etykietę, odznacz „Tylko instalacje z dzisiaj”."], 422, $headers);
            }
        }

        return response()->json(['serial' => $data['serial'], 'zpl' => $label->render($data['serial'], $key)], 200, $headers);
    }
}
