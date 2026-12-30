<?php

namespace App\Support;

use App\Models\User;

/** Syarikat yang sedang dilayan dalam permintaan ini. */
class Tenant
{
    public ?int $id = null;

    /** Orang yang membuat permintaan ini. Kosong untuk kerja automatik dan halaman pembeli. */
    public ?User $by = null;
}
