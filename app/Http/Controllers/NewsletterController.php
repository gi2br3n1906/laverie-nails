<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\NewsletterSubscriber;
use App\Services\NewsletterService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;

class NewsletterController extends Controller
{
    public function subscribe(Request $request, NewsletterService $newsletter): Response
    {
        $email = mb_strtolower(trim((string) $request->input('email', '')));
        $validator = Validator::make(['email' => $email], [
            'email' => ['required', 'email:rfc', 'max:255'],
        ]);

        if ($validator->fails()) {
            throw new ValidationException($validator);
        }

        $subscriber = DB::transaction(function () use ($email, $request): NewsletterSubscriber {
            $userId = $request->user()?->email === $email ? $request->user()->id : null;

            return NewsletterSubscriber::query()->firstOrCreate(['email' => $email], [
                'user_id' => $userId,
                'subscribed_at' => now(),
            ]);
        });

        if ($subscriber->user_id === null && $request->user()?->email === $email) {
            $subscriber->update(['user_id' => $request->user()->id]);
        }

        $request->session()->put('newsletter_email', $email);

        if ($subscriber->redeemed_at !== null) {
            $status = __('ui.flash.newsletter_already_redeemed');
        } elseif (! $newsletter->hasOrderHistory($subscriber->user_id, $email)) {
            $status = __('ui.flash.newsletter_discount_active');
        } else {
            $status = __('ui.flash.newsletter_already_subscribed');
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => $status]);
        }

        return back()->with('newsletter_status', $status);
    }
}
