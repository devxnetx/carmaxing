<?php

namespace App\Services;

use App\Models\Listing;
use App\Models\User;
use App\Support\ActingProfile;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/** Small things that save the seller typing in the ad form. The website and the phone app share them. */
class AdFormHelp
{
    public function __construct(private MarketValueService $marketValue) {}

    /** The name of the unfinished ad in the browser. A person and each company they work for have their own. */
    public static function draftKey(User $user): string
    {
        $company = ActingProfile::company($user);

        return 'user-'.$user->id.($company ? '-company-'.$company->id : '');
    }

    /**
     * Where the last ad of this profile was. Most sellers, and every dealer, post from one place.
     *
     * @return array{region_id: ?int, city: ?string, country_code: ?string}|null
     */
    public function lastLocation(User $user): ?array
    {
        $company = ActingProfile::company($user);

        $last = Listing::query()
            ->where('user_id', $company ? $company->user_id : $user->id)
            ->when(
                $company,
                fn ($query) => $query->where('company_id', $company->id),
                fn ($query) => $query->whereNull('company_id'),
            )
            ->where(fn ($query) => $query->whereNotNull('city')->orWhereNotNull('country_code'))
            ->latest('id')
            ->first(['id', 'region_id', 'city', 'country_code']);

        return $last?->only(['region_id', 'city', 'country_code']);
    }

    /** @return array{average: int, sample_size: int}|null */
    public function similarPrice(Request $request): ?array
    {
        $check = Validator::make($request->query(), [
            'brand_id' => ['required', 'integer'],
            'model_id' => ['required', 'integer'],
            'custom_brand' => ['nullable', 'string', 'max:60'],
            'custom_model' => ['nullable', 'string', 'max:60'],
            'year' => ['required', 'integer', 'min:1950', 'max:'.(date('Y') + 1)],
            'mileage' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'except' => ['nullable', 'integer'],
        ]);

        // Only a hint, so a half filled form gets no hint instead of an error.
        if ($check->fails()) {
            return null;
        }

        $data = $check->validated();

        $car = new Listing(collect($data)->except('except')->all());

        return $this->marketValue->similar($car, isset($data['except']) ? (int) $data['except'] : null);
    }
}
