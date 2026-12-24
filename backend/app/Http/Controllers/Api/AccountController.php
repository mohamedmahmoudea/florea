<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Services\CustomerTokens;
use App\Services\Monthly\MonthlyOffer;
use App\Support\BagLines;
use App\Support\Email;
use App\Support\MonthlyCode;
use App\Support\Phone;
use App\Support\Unfinished;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/**
 * Store accounts for the static storefront (another origin, so bearer tokens, no cookies). Errors are short codes the store
 * turns into its own words in either language: invalid (+ fields), phone_taken, bad_login, bad_password, signed_out.
 */
class AccountController extends Controller
{
    /** bcrypt of a random string nobody knows: checked against when the mobile has no account, so both cases take as long. */
    private const DUMMY_HASH = '$2y$12$5vROe.lmgjQjoCKoMggSQeTgWm/Cv4Mbph17rLsubDTFxXFPposcO';

    public function __construct(private CustomerTokens $tokens, private MonthlyOffer $monthly) {}

    public function register(Request $request): JsonResponse
    {
        $name = trim((string) $request->input('name', ''));
        $phone = is_string($request->input('phone')) ? Phone::normalize($request->input('phone')) : null;
        $password = $request->input('password');

        $bad = [];
        if (mb_strlen($name) < 2 || mb_strlen($name) > 80) {
            $bad[] = 'name';
        }
        if ($phone === null) {
            $bad[] = 'phone';
        }
        if (! $this->passwordOk($password)) {
            $bad[] = 'password';
        }
        // asked for (never required) only while «كود الخصم الشهري» is on: it is where the reminder goes
        $typed = $request->input('email');
        $wanted = filled($typed) && MonthlyCode::on() !== null;
        $email = $wanted ? Email::clean($typed) : null;
        if ($wanted && $email === null) {
            $bad[] = 'email';
        }
        if ($bad) {
            return response()->json(['error' => 'invalid', 'fields' => $bad], 422);
        }
        if (Customer::where('phone', $phone)->exists()) {
            return response()->json(['error' => 'phone_taken'], 422);
        }

        try {
            $customer = Customer::create(['name' => $name, 'phone' => $phone, 'password' => $password, 'last_login_at' => now()] + ($email ? ['email' => $email] : []));
        } catch (UniqueConstraintViolationException) {
            return response()->json(['error' => 'phone_taken'], 422);
        }

        return $this->signedIn($request, $customer, 201);
    }

    public function login(Request $request): JsonResponse
    {
        $phone = is_string($request->input('phone')) ? Phone::normalize($request->input('phone')) : null;
        $password = $request->input('password');
        $customer = $phone !== null ? Customer::where('phone', $phone)->first() : null;

        // the same work and the same answer for an unknown mobile and a wrong password
        $hash = $customer?->password ?? self::DUMMY_HASH;
        $ok = is_string($password) && $password !== '' && Hash::check($password, $hash) && $customer !== null;
        if (! $ok) {
            return response()->json(['error' => 'bad_login'], 422);
        }
        if (Hash::needsRehash($customer->password)) {
            $customer->password = $password;
        }
        $customer->last_login_at = now();
        $customer->save();

        return $this->signedIn($request, $customer, 200);
    }

    public function logout(Request $request): JsonResponse
    {
        $request->attributes->get('customer_token')->delete();

        return response()->json(['ok' => true]);
    }

    public function me(Request $request): JsonResponse
    {
        return response()->json($this->state($request->attributes->get('customer')), 200, [], JSON_UNESCAPED_UNICODE);
    }

    /** «خصوماتي ومكافآتي» again, after an order or when the month has moved on. {"monthly": null} while it is off. */
    public function monthly(Request $request): JsonResponse
    {
        return response()->json(['monthly' => $this->monthly->state($request->attributes->get('customer'))], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /** The address the reminder goes to (empty takes it away), and whether it goes at all. Neither changes who gets the discount. */
    public function reminder(Request $request): JsonResponse
    {
        if (MonthlyCode::on() === null) {
            return response()->json(['monthly' => null]);
        }
        $customer = $request->attributes->get('customer');
        $change = [];
        if ($request->has('email')) {
            $email = Email::clean($request->input('email'));
            if ($email === null && filled($request->input('email'))) {
                return response()->json(['error' => 'invalid', 'fields' => ['email']], 422);
            }
            $change['email'] = $email;
        }
        if ($request->has('reminder')) {
            $change['reminder_off_at'] = $request->boolean('reminder') ? null : ($customer->reminder_off_at ?? now());
        }
        if ($change !== []) {
            $customer->update($change);
        }

        return $this->monthly($request);
    }

    /** Replaces the favourites (product ids). */
    public function favourites(Request $request): JsonResponse
    {
        $ids = BagLines::favourites($request->input('favourites'));
        if ($ids === null) {
            return response()->json(['error' => 'invalid', 'fields' => ['favourites']], 422);
        }
        $customer = $request->attributes->get('customer');
        $customer->update(['favourites' => $ids]);

        return response()->json(['favourites' => $ids]);
    }

    /** Replaces the bag (the store's own cart lines). */
    public function bag(Request $request): JsonResponse
    {
        $lines = BagLines::clean($request->input('bag'));
        if ($lines === null) {
            return response()->json(['error' => 'invalid', 'fields' => ['bag']], 422);
        }
        $customer = $request->attributes->get('customer');
        $customer->update(['bag' => $lines]);

        return response()->json(['bag' => $lines], 200, [], JSON_UNESCAPED_UNICODE);
    }

    /** New password from the old one; every other signed-in device is signed out. */
    public function password(Request $request): JsonResponse
    {
        $customer = $request->attributes->get('customer');
        $current = $request->input('current');
        if (! is_string($current) || ! Hash::check($current, $customer->password)) {
            return response()->json(['error' => 'bad_password'], 422);
        }
        if (! $this->passwordOk($request->input('password'))) {
            return response()->json(['error' => 'invalid', 'fields' => ['password']], 422);
        }
        $customer->update(['password' => $request->input('password')]);
        $this->tokens->revokeAll($customer, $request->attributes->get('customer_token'));

        return response()->json(['ok' => true]);
    }

    private function passwordOk(mixed $p): bool
    {
        return is_string($p) && mb_strlen($p) >= 8 && strlen($p) <= 72; // bcrypt reads 72 bytes
    }

    private function signedIn(Request $request, Customer $customer, int $status): JsonResponse
    {
        Unfinished::forget($request); // whatever number this browser had typed first

        return response()->json(['token' => $this->tokens->issue($customer)] + $this->state($customer), $status, [], JSON_UNESCAPED_UNICODE);
    }

    private function state(Customer $customer): array
    {
        $monthly = $this->monthly->state($customer);

        return ($monthly ? ['monthly' => $monthly] : []) + [
            'customer' => ['name' => $customer->name, 'first_name' => $customer->firstName(), 'phone' => $customer->phone],
            'favourites' => $customer->favourites ?? [],
            'bag' => $customer->bag ?? [],
        ];
    }
}
