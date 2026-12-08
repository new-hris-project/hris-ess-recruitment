<?php

namespace App\Http\Middleware;

use App\Services\UserLanguageService;
use Closure;
use Illuminate\Http\Request;

class RememberUserLanguage
{
    public function __construct(private UserLanguageService $languages)
    {
    }

    public function handle(Request $request, Closure $next): mixed
    {
        // Before $next: responses that exit() never reach code after it. The NIK comes from the validated token.
        $this->languages->remember((string) $request->attributes->get('nik', ''), $request);

        return $next($request);
    }
}
