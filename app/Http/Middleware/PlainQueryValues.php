<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Our pages only expect text in the address (?search=...). A list (?search[]=...) is dropped, because it
 * would end in an error page. The admin panel does use lists for its filters.
 */
class PlainQueryValues
{
    public function handle(Request $request, Closure $next)
    {
        if (!$request->is('admin1', 'admin1/*', 'livewire/*')) {
            foreach ($request->query() as $key => $value) {
                if (is_array($value)) {
                    $request->query->remove($key);
                }
            }
        }

        return $next($request);
    }
}
