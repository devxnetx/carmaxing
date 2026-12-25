@if($listing->isAuction() && ! $listing->accepted_bid_id)
    <input type="text" name="cancel_reason" maxlength="500" class="input mt-2 w-full" placeholder="{{ __('messages.auction_cancel_reason') }}" value="{{ old('cancel_reason') }}">
@endif
