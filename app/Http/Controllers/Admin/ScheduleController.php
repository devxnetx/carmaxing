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
            'count_start' => ['nullable', 'date_format:Y-m-d'],
            'count_end' => ['nullable', 'date_format:Y-m-d'],
            'view' => ['nullable', 'in:month,week'],
        ]);

        return response()->json($this->calendar->summaryBetween(
            $data['start'],
            $data['end'],
            $data['count_start'] ?? null,
            $data['count_end'] ?? null,
            $data['view'] ?? 'month',
        ));
    }

    public function store(Request $request): JsonResponse
    {
        $entry = ScheduleEntry::query()->create($this->attributes($request));

        return response()->json(['id' => $entry->id], 201);
    }

    public function update(Request $request, ScheduleEntry $entry): JsonResponse
    {
        $entry->update($this->attributes($request, $entry));

        return response()->json(['id' => $entry->id]);
    }

    public function complete(Request $request, ScheduleEntry $entry): JsonResponse
    {
        $data = $this->validated($request, [
            'occurrence_on' => ['required', 'date_format:Y-m-d'],
            'completed' => ['required', 'boolean'],
        ]);

        $entry->update([
            'completed_keys' => $this->keys($entry->completed_keys ?? [], $data['occurrence_on'], $request->boolean('completed')),
        ]);

        return response()->json(['ok' => true]);
    }

    public function destroy(ScheduleEntry $entry): JsonResponse
    {
        $entry->delete();

        return response()->json(['ok' => true]);
    }

    /**
     * @return array<string, mixed>
     */
    private function attributes(Request $request, ?ScheduleEntry $existing = null): array
    {
        $data = $this->validated($request, [
            'type' => ['required', 'in:event,expense'],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'amount' => ['nullable', 'numeric', 'min:0', 'max:1000000'],
            'currency' => ['nullable', 'in:EUR,USD'],
            'color' => ['nullable', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'starts_on' => ['required', 'date_format:Y-m-d'],
            'ends_on' => ['required', 'date_format:Y-m-d', 'after_or_equal:starts_on'],
            'repeats_monthly' => ['sometimes', 'boolean'],
            'completed' => ['sometimes', 'boolean'],
            'occurrence_on' => ['nullable', 'date_format:Y-m-d'],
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

        $occurrence = $data['occurrence_on'] ?? $data['starts_on'];
        $keys = $this->keys($existing?->completed_keys ?? [], $occurrence, $request->boolean('completed'));

        return [
            'type' => $data['type'],
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'amount_cents' => $cents,
            'currency' => $cents === null ? 'EUR' : ($data['currency'] ?? 'EUR'),
            'color' => $this->color($data['color'] ?? null, $existing),
            'starts_on' => $data['starts_on'],
            'ends_on' => $data['ends_on'],
            'repeats_monthly' => $repeats,
            'completed_keys' => $keys,
        ];
    }

    /**
     * @param  array<int, string>  $keys
     * @return array<int, string>
     */
    private function keys(array $keys, string $occurrence, bool $completed): array
    {
        $keys = array_values(array_filter($keys, fn (string $key) => $key !== $occurrence));

        if ($completed) {
            $keys[] = $occurrence;
        }

        return $keys;
    }

    private function color(?string $color, ?ScheduleEntry $existing = null): string
    {
        if (is_string($color) && preg_match('/^#[0-9a-fA-F]{6}$/', $color) === 1) {
            return strtolower($color);
        }

        if ($existing !== null) {
            return $existing->color();
        }

        $index = ScheduleEntry::query()->count() % count(ScheduleEntry::PALETTE);

        return ScheduleEntry::PALETTE[$index];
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
