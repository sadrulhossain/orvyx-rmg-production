<?php

namespace App\Http\Middleware;

use App\Models\Operator;
use App\Models\User;
use App\Support\Audit;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

/**
 * Every change made from a station account names an operator: headers X-Operator-Code and X-Operator-Pin. The PIN
 * adds to the sign-in and never replaces it. Wrong PINs are counted, logged and lock the operator for a while.
 */
class RequireOperatorPin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->getAttribute('is_station') && ! $request->isMethodSafe() && ! $request->is('api/v1/logout', 'api/v1/alerts/read')) {
            $request->attributes->set('operator', $this->verify((string) $request->header('X-Operator-Code'), (string) $request->header('X-Operator-Pin')));
        }

        return $next($request);
    }

    private function verify(string $code, string $pin): Operator
    {
        if ($code === '' || $pin === '') {
            $this->refuse('Enter your operator number and PIN.');
        }

        // The failure is returned, not thrown, so the count of attempts is committed.
        $result = DB::transaction(function () use ($code, $pin): Operator|string {
            $operator = Operator::query()->where('code', $code)->where('is_active', true)->lockForUpdate()->first();

            if ($operator === null) {
                return 'Wrong operator number or PIN.';
            }

            if ($operator->locked_until?->isFuture()) {
                return 'Too many wrong PINs. Try again later or ask for a new PIN.';
            }

            if (Hash::check($pin, $operator->pin_hash)) {
                if ($operator->failed_attempts > 0) {
                    $operator->update(['failed_attempts' => 0, 'locked_until' => null]);
                }

                return $operator;
            }

            $attempts = $operator->failed_attempts + 1;
            $locked = $attempts >= (int) config('production.pin_attempts');
            Audit::record($locked ? 'pin_locked' : 'pin_failed', $operator);
            $operator->update([
                'failed_attempts' => $locked ? 0 : $attempts,
                'locked_until' => $locked ? now()->addMinutes((int) config('production.pin_lock_minutes')) : null,
            ]);

            return 'Wrong operator number or PIN.';
        });

        return $result instanceof Operator ? $result : $this->refuse($result);
    }

    private function refuse(string $message): never
    {
        throw ValidationException::withMessages(['operator_pin' => $message]);
    }
}
