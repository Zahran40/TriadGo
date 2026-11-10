<?php

// Only overrides the keys below; every other Livewire option keeps its package default
// (Livewire merges this file with its own config).

return [

    /*
    |---------------------------------------------------------------------------
    | Navigate (SPA Mode)
    |---------------------------------------------------------------------------
    |
    | The Filament admin panel uses SPA mode (wire:navigate) so switching pages
    | does not reload all CSS/JS. The progress bar is made fully transparent so
    | the admin panel looks exactly the same as before.
    |
    | Note: do NOT set 'show_progress_bar' to false - in Livewire 3.6 that
    | triggers a JS error ("Alpine is not defined") that breaks Livewire.
    |
    */

    'navigate' => [
        'show_progress_bar' => true,
        'progress_bar_color' => 'transparent',
    ],

];
