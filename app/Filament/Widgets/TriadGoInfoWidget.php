<?php

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;
use Livewire\Attributes\Lazy;

// Lazy widgets are loaded together in ONE bundled request instead of one request per widget
#[Lazy(isolate: false)]
class TriadGoInfoWidget extends Widget
{
    protected static string $view = 'filament.widgets.triadgo-info-widget';
    
    protected static ?int $sort = -1;
    
    protected int | string | array $columnSpan = 1;
}
