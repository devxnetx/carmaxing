<?php

namespace App\Support;

use Illuminate\Http\RedirectResponse;
use Illuminate\Pagination\LengthAwarePaginator;

final class LastPage
{
    /** Sends a page number past the end to the last page, with the same filters. */
    public static function redirect(LengthAwarePaginator $page): ?RedirectResponse
    {
        return $page->currentPage() > $page->lastPage()
            ? redirect()->to($page->url($page->lastPage()))
            : null;
    }
}
