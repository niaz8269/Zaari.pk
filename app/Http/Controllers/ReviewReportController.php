<?php

namespace App\Http\Controllers;

use App\Models\Review;
use App\Models\ReviewReport;
use Illuminate\Http\Request;

/** Customers can flag a published review for staff to look at. Nothing is hidden automatically. */
class ReviewReportController extends Controller
{
    public function store(Request $request, Review $review)
    {
        abort_unless($review->status === 'approved', 404);
        $data = $request->validate(['reason' => ['required', 'in:'.implode(',', array_keys(ReviewReport::REASONS))], 'note' => ['nullable', 'string', 'max:300']]);

        // One report per person per review, recognised by a hash (the IP address itself is never stored).
        $hash = hash('sha256', $request->ip().'|'.$request->userAgent().'|'.config('app.key'));
        ReviewReport::firstOrCreate(['review_id' => $review->id, 'reporter_hash' => $hash], ['reason' => $data['reason'], 'note' => $data['note'] ?? null]);

        return back()->with('status', 'Thank you. We will look at this review.');
    }
}
