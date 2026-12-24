<?php

namespace App\Support\Livewire;

use Livewire\WithPagination;

/** Livewire pagination with the hammana design (Persian digits, RTL). */
trait WithZaryabPagination
{
    use WithPagination;

    public function paginationView(): string
    {
        return 'components.ui.pagination-livewire';
    }

    public function paginationSimpleView(): string
    {
        return 'components.ui.pagination-livewire-simple';
    }
}
