<?php

namespace App\Services\Emails;

use App\Mail\AccountDeletedMail;
use App\Mail\AccountDeletionCodeMail;
use App\Mail\AccountingPackageMail;
use App\Mail\AuctionNoticeMail;
use App\Mail\ContactMessageMail;
use App\Mail\FavoriteListingArchivedMail;
use App\Mail\FavoriteListingPriceChangeMail;
use App\Mail\FiscalDocumentMail;
use App\Mail\LeadInviteMail;
use App\Mail\ListingExpiryMail;
use App\Mail\ListingInquiryMail;
use App\Mail\LoginCodeMail;
use App\Mail\MarketingEmail;
use App\Mail\NewListingsDigestMail;
use App\Mail\PriceDigestMail;
use App\Mail\ProformaMail;
use App\Mail\QuietListingMail;
use App\Mail\SavedSearchAlertMail;
use App\Mail\SiteNewsMail;
use App\Mail\StaffInviteMail;
use App\Mail\SuspensionNoticeMail;
use App\Mail\TeamNoticeMail;
use App\Mail\TenderBidLeadsMail;
use App\Mail\WelcomeMail;
use App\Mail\WithdrawalMail;
use App\Models\Company;
use App\Models\CompanySetting;
use App\Models\ContactMessage;
use App\Models\CreditNote;
use App\Models\Invoice;
use App\Models\Lead;
use App\Models\Listing;
use App\Models\ListingPriceChange;
use App\Models\SavedSearch;
use App\Models\SiteNewsPost;
use App\Models\Tender;
use App\Models\TenderBid;
use App\Models\User;
use App\Models\WalletRefund;
use App\Models\WalletTopup;
use App\Services\Accounting\FiscalDocument;
use App\Services\SiteNewsService;
use App\Support\Money;
use Illuminate\Mail\Mailable;
use Illuminate\Support\Collection;

/**
 * One of every email the site can send, with made-up people and amounts, for the admin page.
 * Nothing here is saved. A new email class has to get a sample here, a test checks it.
 */
class EmailSamples
{
    /** Every sample with the group it is listed under. */
    private const GROUPS = [
        'account' => ['login_code', 'welcome', 'delete_code', 'deleted', 'suspended', 'suspended_company', 'staff_invite'],
        'buyers' => ['saved_search', 'saved_search_auctions', 'price_digest', 'new_listings', 'favorite_price', 'favorite_gone'],
        'sellers' => ['inquiry', 'quiet', 'expiry_free', 'expiry_paid'],
        'auctions' => [
            'auction_new_bid', 'auction_outbid', 'auction_ending_soon', 'auction_closed_seller', 'auction_closed_bidder', 'auction_you_won',
            'auction_accepted_other', 'auction_cancelled', 'auction_restarted', 'auction_dropped', 'leads_again',
        ],
        'payments' => ['proforma', 'invoice', 'credit_note', 'withdrawal'],
        'marketing' => ['news', 'news_important', 'lead', 'letter', 'letter_personal'],
        'team' => ['contact', 'team_import', 'team_alert', 'team_withdrawal', 'team_package'],
    ];

    /** @var Collection<int, Listing>|null */
    private ?Collection $cars = null;

    public function __construct(
        private FiscalDocument $documents,
        private EmailPreferences $preferences,
    ) {}

    /** @return list<string> */
    public static function keys(): array
    {
        return array_merge(...array_values(self::GROUPS));
    }

    /** @return array<string, list<string>> */
    public static function groups(): array
    {
        return self::GROUPS;
    }

    /** The place in the list, so that people can say "change number 12". */
    public static function number(string $key): string
    {
        return str_pad((string) (array_search($key, self::keys(), true) + 1), 2, '0', STR_PAD_LEFT);
    }

    /**
     * The email as this address would get it. When the address has an account, the
     * unsubscribe link is the real one of that account.
     */
    public function make(string $key, string $address, string $locale): Mailable
    {
        $before = app()->getLocale();
        app()->setLocale($locale);

        try {
            return $this->build($key, $address, $this->person($address, $locale))->locale($locale);
        } finally {
            app()->setLocale($before);
        }
    }

    private function build(string $key, string $address, User $person): Mailable
    {
        if (str_starts_with($key, 'auction_')) {
            $kind = substr($key, strlen('auction_'));
            $amount = in_array($kind, ['new_bid', 'outbid', 'you_won', 'accepted_other'], true) ? 14200 : null;

            return new AuctionNoticeMail($this->auction($kind), $person, $kind, $amount, $kind === 'cancelled' ? __('emails.samples.cancel_reason') : '');
        }

        return match ($key) {
            'login_code' => new LoginCodeMail('482913'),
            'welcome' => new WelcomeMail($person),
            'delete_code' => new AccountDeletionCodeMail('305718'),
            'deleted' => new AccountDeletedMail(true, 2500),
            'suspended' => new SuspensionNoticeMail(__('emails.samples.reason')),
            'suspended_company' => new SuspensionNoticeMail(__('emails.samples.reason'), __('emails.samples.company')),
            'staff_invite' => new StaffInviteMail($this->company()),

            'saved_search' => new SavedSearchAlertMail($this->search($person), 3, 48, null, $this->cars()->take(3)),
            'saved_search_auctions' => new SavedSearchAlertMail($this->search($person), 0, 48, $this->cars()->take(2)->map(fn (Listing $car) => $this->asAuction($car))),
            'price_digest' => new PriceDigestMail($person, $this->cars()->map(fn (Listing $car) => $this->priceChange($car))),
            'new_listings' => new NewListingsDigestMail($person, $this->cars()),
            'favorite_price' => new FavoriteListingPriceChangeMail($this->car(), $this->priceChange($this->car()), $person),
            'favorite_gone' => new FavoriteListingArchivedMail($this->car(), $person),

            'inquiry' => new ListingInquiryMail($this->car(), $this->buyer(), __('emails.samples.message')),
            'quiet' => new QuietListingMail($this->car(), $person),
            'expiry_free' => new ListingExpiryMail($this->expiring(false), $person),
            'expiry_paid' => new ListingExpiryMail($this->expiring(true), $person),

            'leads_again' => new TenderBidLeadsMail($this->tenderBid(), $person),

            'proforma' => $this->proforma($person),
            'invoice' => new FiscalDocumentMail(
                $this->documents->invoicePdf($this->invoice($address)),
                'primer-faktura.pdf',
                __('emails.invoice.title_invoice', ['number' => $this->invoice($address)->number]),
                route('payments.index'),
                now('Europe/Sofia')->addDays(14)->format('d.m.Y'),
            ),
            'credit_note' => new FiscalDocumentMail(
                $this->documents->creditNotePdf($this->creditNote($address)),
                'primer-kreditno-izvestie.pdf',
                __('emails.invoice.title_credit', ['number' => $this->creditNote($address)->number]),
            ),
            'withdrawal' => new WithdrawalMail($this->refund($address)),

            'news' => new SiteNewsMail($this->news(SiteNewsService::TARGET_SUBSCRIBERS, 'news'), $person),
            'news_important' => new SiteNewsMail($this->news(SiteNewsService::TARGET_IMPORTANT, 'important'), $person),
            'lead' => new LeadInviteMail(new Lead(['name' => __('emails.samples.company'), 'email' => $address])),
            'letter' => new MarketingEmail(__('emails.samples.letter_title'), __('emails.samples.letter_body'), $address, $address),
            'letter_personal' => new MarketingEmail(__('emails.samples.letter_title'), __('emails.samples.letter_body'), $address),

            'contact' => new ContactMessageMail($this->contactMessage()),
            'team_import' => new TeamNoticeMail(...$this->importNotice()),
            'team_alert' => new TeamNoticeMail(__('emails.alerts', ['kind' => 'transfer_unmatched']), __('emails.team.alert_title'), __('emails.samples.alert'), route('admin.billing.index')),
            'team_withdrawal' => new TeamNoticeMail(
                __('emails.team.withdrawal_subject', ['number' => $this->invoice($address)->number]),
                __('emails.team.withdrawal_title'),
                __('emails.team.withdrawal_text', ['number' => $this->invoice($address)->number, 'amount' => Money::euros(5000)]),
                route('admin.billing.index'),
            ),
            'team_package' => new AccountingPackageMail(__('emails.team.package_title').' 11.2026', __('emails.samples.package'), [
                ['name' => 'primer.csv', 'contents' => "\u{FEFF}Пример;1240,00\r\n", 'mime' => 'text/csv'],
            ]),
        };
    }

    /** @return array{string, string, string, string} */
    private function importNotice(): array
    {
        return [
            __('emails.team.import_title'),
            __('emails.team.import_title'),
            __('admin.us_import_overdue', ['time' => now('Europe/Sofia')->subDays(2)->format('d.m.Y H:i')]).' '
                .__('admin.us_import_overdue_effect', ['days' => config('us_auctions.stale_after_days')]),
            route('admin.imports.index'),
        ];
    }

    private function person(string $address, string $locale): User
    {
        return $this->preferences->accountOf($address)
            ?? new User(['name' => __('emails.samples.person'), 'email' => $address, 'locale' => $locale]);
    }

    private function buyer(): User
    {
        return new User(['name' => __('emails.samples.buyer'), 'email' => 'maria@example.com']);
    }

    private function company(): Company
    {
        return new Company(['name' => __('emails.samples.company')]);
    }

    /**
     * Ads that are public right now, so the photos and links look like in a real email.
     *
     * @return Collection<int, Listing>
     */
    private function cars(): Collection
    {
        if ($this->cars === null) {
            $this->cars = Listing::query()
                ->inMarket()
                ->where('pricing_type', 'fixed')
                ->where('price', '>', 0)
                ->whereHas('images')
                ->with(['brand', 'model.parent', 'images', 'company'])
                ->latest('first_published_at')
                ->limit(4)
                ->get()
                ->toBase();

            if ($this->cars->isEmpty()) {
                $this->cars = collect([$this->madeUpCar()]);
            }
        }

        // Copies, because a sample changes the price or the dates.
        return $this->cars->map(fn (Listing $car) => clone $car);
    }

    private function car(): Listing
    {
        return $this->cars()->first();
    }

    private function madeUpCar(): Listing
    {
        $car = (new Listing)->forceFill([
            'slug' => 'primer',
            'title' => 'BMW 320d xDrive',
            'year' => 2019,
            'mileage' => 98000,
            'fuel_type' => 'diesel',
            'price' => 18900,
            'pricing_type' => 'fixed',
        ]);

        return $car->setRelation('brand', null)->setRelation('model', null)->setRelation('images', collect())->setRelation('company', null);
    }

    private function auction(string $kind): Listing
    {
        $car = $this->asAuction($this->car());

        if (in_array($kind, ['closed_seller', 'closed_bidder', 'you_won', 'accepted_other', 'cancelled'], true)) {
            $car->auction_ends_at = now()->subMinute();
        } elseif ($kind === 'restarted') {
            $car->auction_ends_at = now()->addDays(14);
        } elseif ($kind === 'dropped') {
            return $this->car();
        }

        return $car;
    }

    private function asAuction(Listing $car): Listing
    {
        return $car->forceFill([
            'pricing_type' => 'auction',
            'status' => 'published',
            'accepted_bid_id' => null,
            'price' => 13500,
            'auction_start_price' => 12000,
            'auction_ends_at' => now()->addMinutes(55),
        ])->setRelation('bids', collect());
    }

    private function expiring(bool $freeRenewalUsed): Listing
    {
        return $this->car()->forceFill(['free_renewal_used' => $freeRenewalUsed, 'expires_at' => now()->addDays(7)]);
    }

    private function priceChange(Listing $car): ListingPriceChange
    {
        return (new ListingPriceChange)->forceFill([
            'old_price' => (int) $car->price + 900,
            'new_price' => (int) $car->price,
        ])->setRelation('listing', $car);
    }

    private function search(User $person): SavedSearch
    {
        return (new SavedSearch(['name' => __('emails.samples.search'), 'filters' => ['price_to' => 20000]]))->setRelation('user', $person);
    }

    private function tenderBid(): TenderBid
    {
        $car = $this->car();
        $tender = (new Tender)->forceFill([
            'slug' => 'primer',
            'year' => $car->year,
            'mileage' => $car->mileage,
            'fuel_type' => $car->fuel_type,
            'starting_price' => 12000,
            'current_high_bid_amount' => 13500,
            'ends_at' => now()->addDay(),
        ]);
        $tender->setRelation('brand', $car->brand)->setRelation('model', $car->model)->setRelation('images', $car->images);

        return (new TenderBid(['amount' => 13500]))->setRelation('tender', $tender);
    }

    /** @return array<string, mixed> */
    private function sale(): array
    {
        $quote = CompanySetting::current()->quote(5000);

        return [
            'net_cents' => $quote['net'],
            'vat_rate' => $quote['rate'],
            'vat_cents' => $quote['vat'],
            'gross_cents' => $quote['gross'],
            'seller' => CompanySetting::current()->seller(),
            'customer_type' => 'b2c',
            'customer_name' => __('emails.samples.person', [], 'bg'),
            'customer_address' => 'гр. София, ул. Примерна 1',
            'customer_country' => 'BG',
        ];
    }

    private function invoice(string $address): Invoice
    {
        return (new Invoice([
            ...$this->sale(),
            'number' => 'TEST-001',
            'order_number' => 'TEST-001',
            'issue_date' => now('Europe/Sofia')->toDateString(),
            'tax_event_date' => now('Europe/Sofia')->toDateString(),
            'issued_at' => now(),
            'currency' => 'EUR',
            'payment_method' => Invoice::CARD,
            'customer_email' => $address,
            'stripe_charge_id' => 'ch_sample',
            'is_sample' => true,
        ]))->setRelation('user', null);
    }

    private function creditNote(string $address): CreditNote
    {
        $sale = $this->sale();

        return (new CreditNote([
            'number' => 'TEST-002',
            'issue_date' => now('Europe/Sofia')->toDateString(),
            'issued_at' => now(),
            'net_cents' => $sale['net_cents'],
            'vat_rate' => $sale['vat_rate'],
            'vat_cents' => $sale['vat_cents'],
            'gross_cents' => $sale['gross_cents'],
            'seller' => $sale['seller'],
            'is_test' => true,
        ]))->setRelation('invoice', $this->invoice($address));
    }

    private function refund(string $address): WalletRefund
    {
        return (new WalletRefund)->forceFill(['gross_cents' => 5000, 'created_at' => now()])->setRelation('invoice', $this->invoice($address));
    }

    private function proforma(User $person): ProformaMail
    {
        $topup = (new WalletTopup([
            ...$this->sale(),
            'payment_method' => WalletTopup::BANK_TRANSFER,
            // A number that starts with PF-T gets the stamp "test, not for the books" on the document.
            'proforma_number' => 'PF-T-001',
            'order_number' => 'PF-T-001',
            'expires_at' => now()->addDays(7),
            'bank_details' => ['holder' => 'Пример ООД', 'iban' => 'BG00XXXX00000000000000', 'bic' => 'XXXXBGSF', 'reference' => 'PF-T-001'],
        ]))->forceFill(['created_at' => now()])->setRelation('user', $person);

        return new ProformaMail($topup, $this->documents->proformaPdf($topup));
    }

    private function news(string $target, string $text): SiteNewsPost
    {
        return new SiteNewsPost([
            'title' => __('emails.samples.'.$text.'_title'),
            'body' => __('emails.samples.'.$text.'_body'),
            'recipient_target' => $target,
        ]);
    }

    private function contactMessage(): ContactMessage
    {
        return (new ContactMessage)->forceFill([
            'name' => __('emails.samples.buyer'),
            'email' => 'maria@example.com',
            'message' => __('emails.samples.message'),
            'locale' => app()->getLocale(),
            'created_at' => now(),
        ]);
    }
}
