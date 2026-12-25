<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ScheduleEntry;
use App\Services\ScheduleCalendar;
use Carbon\Carbon;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\View\View;

class ScheduleController extends Controller
{
    public function __construct(
        private ScheduleCalendar $calendar,
    ) {}

    public function index(): View
    {
        return view('admin.schedule.index');
    }

    public function events(Request $request): JsonResponse
    {
        $data = $this->validated($request, [
            'start' => ['required', 'date_format:Y-m-d'],
            'end' => ['required', 'date_format:Y-m-d', 'after:start'],
        ]);

        return response()->json($this->calendar->summaryBetween($data['start'], $data['end']));
    }

    public function store(Request $request): JsonResponse
    {
        $entry = ScheduleEntry::query()->create($this->attributes($request));

        return response()->json(['id' => $entry->id], 201);
    }

    public function update(Request $request, ScheduleEntry $entry): JsonResponse
    {
        $entry->update($this->attributes($request));

        return response()->json(['id' => $entry->id]);
    }

    public function destroy(ScheduleEntry $entry): JsonResponse
    {
        $entry->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Request $request): array
    {
        $data = $this->validated($request, [
            'type' => ['required', 'in:event,expense'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'currency' => ['nullable', 'in:EUR,USD'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'repeats_monthly' => ['sometimes', 'boolean'],
        ]);

        $repeats = $request->boolean('repeats_monthly');
        $amount = $request->input('amount');
        $cents = ($amount === null || $amount === '') ? null : (int) round(((float) $amount) * 100);

        if ($data['type'] === ScheduleEntry::EXPENSE && $cents === null) {
            $this->fail(['amount' => __('admin.schedule_amount_required')]);
        }

        if ($repeats) {
            $start = Carbon::createFromFormat('Y-m-d', $data['starts_on']);
            $end = Carbon::createFromFormat('Y-m-d', $data['ends_on']);

            if ($start->format('Y-m') !== $end->format('Y-m')) {
                $this->fail(['ends_on' => __('admin.schedule_month_span')]);
            }
        }

        return [
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'amount_cents' => $cents,
            'currency' => $cents === null ? 'EUR' : ($data['currency'] ?? 'EUR'),
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'repeats_monthly' => $repeats,
        ];
    }

    /**
     * These routes are fetched by the calendar. Validation must answer with JSON,
     * because the app only renders JSON errors for /api routes.
     *
     * @param  array<string, mixed>  $rules
     * @return array<string, mixed>
     */
    private function validated(Request $request, array $rules): array
    {
        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            $this->fail($validator->errors()->toArray());
        }

        return $validator->validated();
    }

    /**
     * @param  array<string, array<int, string>|string>  $errors
     */
    private function fail(array $errors): never
    {
        $normalized = [];

        foreach ($errors as $field => $messages) {
            $normalized[$field] = array_values((array) $messages);
        }

        throw new HttpResponseException(response()->json([
            'message' => $normalized[array_key_first($normalized)][0] ?? '',
            'errors' => $normalized,
        ], 422));
    }
}
