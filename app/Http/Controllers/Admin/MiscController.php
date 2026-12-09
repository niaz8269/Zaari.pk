<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivityLog;
use App\Models\Cart;
use App\Models\NewsletterSubscriber;
use App\Models\Product;
use App\Models\Review;
use App\Models\StockNotification;
use App\Models\User;
use App\Support\Admin;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class MiscController extends Controller
{
    // ---- Reviews ----
    public function reviews(Request $request)
    {
        $reviews = Review::with(['product', 'reports'])->withCount(['reports as open_reports' => fn ($q) => $q->whereNull('handled_at')])
            ->when($request->query('status') === 'reported', fn ($q) => $q->whereHas('reports', fn ($r) => $r->whereNull('handled_at')))
            ->when(in_array($request->query('status'), ['pending', 'approved', 'rejected'], true), fn ($q) => $q->where('status', $request->query('status')))
            ->latest()->paginate(25)->withQueryString();

        return view('admin.reviews', compact('reviews'));
    }

    public function reviewUpdate(Request $request, Review $review)
    {
        $data = $request->validate(['status' => 'required|in:approved,rejected,pending']);
        $review->update($data);
        $this->refreshRating($review->product_id);
        Admin::log('review_'.$data['status'], $review);

        return back()->with('status', 'Review '.$data['status'].'.');
    }

    /** A public reply from the store, shown under the review. Empty text removes it. */
    public function reviewReply(Request $request, Review $review)
    {
        $data = $request->validate(['reply' => ['nullable', 'string', 'max:600']]);
        $text = trim((string) ($data['reply'] ?? ''));
        $review->forceFill($text === '' ? ['reply' => null, 'replied_at' => null, 'replied_by' => null] : ['reply' => $text, 'replied_at' => now(), 'replied_by' => auth()->id()])->save();
        Admin::log($text === '' ? 'review_reply_removed' : 'review_replied', $review);

        return back()->with('status', $text === '' ? 'Reply removed.' : 'Reply saved. It shows under the review once the review is approved.');
    }

    /** Close the open customer reports on a review (it stays as it is; reject or delete it separately). */
    public function reviewReportsHandled(Review $review)
    {
        $n = $review->reports()->whereNull('handled_at')->update(['handled_at' => now()]);
        Admin::log('review_reports_handled', $review, $n.' report(s)');

        return back()->with('status', 'Reports marked as handled.');
    }

    public function reviewDestroy(Review $review)
    {
        $pid = $review->product_id;
        $review->delete();
        $this->refreshRating($pid);

        return back()->with('status', 'Review deleted.');
    }

    protected function refreshRating(int $productId): void
    {
        $agg = Review::where('product_id', $productId)->where('status', 'approved')->selectRaw('avg(rating) a, count(*) c')->first();
        Product::whereKey($productId)->update(['rating_avg' => round($agg->a ?? 0, 2), 'rating_count' => (int) $agg->c]);
    }

    // ---- Newsletter ----
    public function subscribers(Request $request)
    {
        $subs = NewsletterSubscriber::latest()->paginate(40);
        $counts = ['active' => NewsletterSubscriber::whereNull('unsubscribed_at')->where('email_consent', true)->count(), 'total' => NewsletterSubscriber::count()];

        return view('admin.subscribers', compact('subs', 'counts'));
    }

    public function subscribersExport()
    {
        $rows = NewsletterSubscriber::whereNull('unsubscribed_at')->where('email_consent', true)->get();

        return response()->streamDownload(function () use ($rows) {
            $o = fopen('php://output', 'w');
            fputcsv($o, ['email', 'phone', 'whatsapp_consent', 'source', 'subscribed_at']);
            foreach ($rows as $r) fputcsv($o, [$r->email, $r->phone, (int) $r->whatsapp_consent, $r->source, $r->created_at]);
            fclose($o);
        }, 'zaari-subscribers-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv']);
    }

    // ---- Abandoned carts & back-in-stock demand ----
    public function carts()
    {
        $carts = Cart::with('user', 'items')->whereHas('items')->where('last_activity_at', '<', now()->subHour())->latest('last_activity_at')->paginate(25);
        $demand = StockNotification::with('variant.product')->whereNull('notified_at')->latest()->limit(50)->get()->groupBy('product_variant_id');

        return view('admin.carts', compact('carts', 'demand'));
    }

    // ---- Staff users ----
    public function users()
    {
        return view('admin.users', ['users' => User::whereIn('role', array_keys(config('zaari.roles')))->orderBy('name')->get()]);
    }

    public function userStore(Request $request)
    {
        $data = $request->validate([
            'name' => 'required|string|max:120', 'email' => 'required|email|unique:users,email',
            'role' => ['required', Rule::in(array_keys(config('zaari.roles')))], 'password' => ['required', Password::min(10)],
        ]);
        $u = new User(['name' => $data['name'], 'email' => $data['email'], 'password' => $data['password'], 'email_verified_at' => now()]);
        $u->forceFill(['role' => $data['role'], 'is_active' => true])->save();
        Admin::log('staff_created', $u, $u->email);

        return back()->with('status', 'Staff user created.');
    }

    public function userUpdate(Request $request, User $user)
    {
        abort_if($user->id === auth()->id(), 422, 'You cannot change your own role or status.');
        $data = $request->validate(['role' => ['required', Rule::in(array_merge(array_keys(config('zaari.roles')), ['customer']))]]);
        $user->forceFill(['role' => $data['role'], 'is_active' => $request->boolean('is_active')])->save();
        Admin::log('staff_updated', $user, "{$user->email}: {$data['role']}");

        return back()->with('status', 'User updated.');
    }

    // ---- Activity log ----
    public function activity()
    {
        return view('admin.activity', ['logs' => AdminActivityLog::with('user')->latest('id')->paginate(50)]);
    }
}
