<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LeadCampaign;
use App\Models\LeadMessage;
use App\Models\Product;
use App\Services\CampaignService;
use App\Services\LeadMatchingService;
use Illuminate\Http\Request;

class CampaignController extends Controller
{
    public function __construct(protected CampaignService $campaigns, protected LeadMatchingService $matching) {}

    public function index()
    {
        $list = LeadCampaign::with('product:id,name')->latest('id')->paginate(20);

        return view('admin.campaigns.index', ['campaigns' => $list, 'sender' => $this->campaigns->sender()]);
    }

    public function create(Request $request)
    {
        $products = Product::where('status', 'active')->latest('id')->limit(300)->get(['id', 'name', 'sku']);
        $product = $request->filled('product') ? Product::find($request->query('product')) : null;
        $counts = $product ? $this->matching->counts($product) : null;

        return view('admin.campaigns.create', ['products' => $products, 'product' => $product, 'counts' => $counts, 'sender' => $this->campaigns->sender(), 'preview' => $product ? $this->campaigns->render(['Ayesha', $product->name, number_format((int) ($product->sale_price ?: $product->price)), route('product.show', $product->slug)]) : null]);
    }

    public function store(Request $request)
    {
        $d = $request->validate(['name' => ['required', 'string', 'min:3', 'max:140'], 'product_id' => ['required', 'exists:products,id']]);
        $c = $this->campaigns->create($d['name'], Product::findOrFail($d['product_id']), $request->user()->id);

        return redirect()->route('admin.campaigns.show', $c)->with('status', 'Campaign saved as a draft. Nothing has been sent.');
    }

    public function show(LeadCampaign $campaign)
    {
        $campaign->load('product');

        return view('admin.campaigns.show', ['campaign' => $campaign, 'stats' => $this->campaigns->stats($campaign), 'messages' => $campaign->messages()->with('lead')->orderBy('id')->paginate(50), 'sender' => $this->campaigns->sender()]);
    }

    public function launch(Request $request, LeadCampaign $campaign)
    {
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Please confirm that these customers agreed to receive new-arrival messages.']);
        try {
            $this->campaigns->launch($campaign, $request->user()->id);
        } catch (\DomainException $e) {
            return back()->withErrors(['launch' => $e->getMessage()]);
        }

        return redirect()->route('admin.campaigns.show', $campaign)->with('status', $this->campaigns->sender()->automated() ? 'Campaign started. Messages are queued and sent a few seconds apart.' : 'Campaign ready. Nothing is sent automatically: open each chat below and mark it sent.');
    }

    public function cancel(LeadCampaign $campaign)
    {
        try { $this->campaigns->cancel($campaign); } catch (\DomainException $e) { return back()->withErrors(['launch' => $e->getMessage()]); }

        return back()->with('status', 'Campaign cancelled. Messages not yet sent will not be sent.');
    }

    public function markSent(Request $request, LeadCampaign $campaign, LeadMessage $message)
    {
        abort_unless($message->lead_campaign_id === $campaign->id, 404);
        try { $this->campaigns->markManualSent($message, $request->user()->id); } catch (\DomainException $e) { return back()->withErrors(['launch' => $e->getMessage()]); }

        return back()->with('status', 'Marked as sent by hand.');
    }

    public function skip(LeadCampaign $campaign, LeadMessage $message)
    {
        abort_unless($message->lead_campaign_id === $campaign->id, 404);
        $this->campaigns->skipManual($message);

        return back()->with('status', 'Skipped.');
    }
}
