<?php

namespace App\View\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class AppLayout extends Component
{
    public function __construct(public ?string $title = null) {}

    public function render(): View
    {
        return auth()->user()?->isStaff()
            ? view('layouts.portal')
            : view('layouts.site');
    }
}
