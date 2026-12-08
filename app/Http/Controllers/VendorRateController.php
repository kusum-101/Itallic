<?php

namespace App\Http\Controllers;

use App\Models\RateRequestVendor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The vendor's page of an RFQ request (vendor-rates, vendor-rates.store), opened from its link (sent on WhatsApp etc.).
 * No login: the long random token in the link is the key. The vendor sees only the lines (item, qty, unit),
 * not the client or the quotation's prices, and fills a rate per line until the deadline. A blank rate means
 * it does not have that item. Saving again replaces its rates.
 */
class VendorRateController extends Controller
{
    public function show($token)
    {
        $vendor = $this->find($token);

        return view('rate-card.vendor', ['vendor' => $vendor, 'rateRequest' => $vendor->rateRequest, 'rates' => $vendor->rates->keyBy('rate_request_line_id')]);
    }

    // rates[line id][rate|remark]
    public function store(Request $request, $token)
    {
        $vendor = $this->find($token);
        $rateRequest = $vendor->rateRequest;

        if (!$rateRequest->isOpen()) {
            return back()->with('error', 'The last date to fill rates has passed, so they can no longer be changed.');
        }

        $request->validate([
            'rates'          => 'nullable|array',
            // 0 = the vendor doesn't have the item (kept with its remark, but never counted as a rate)
            'rates.*.rate'   => 'nullable|numeric|min:0|max:9999999999999.99',
            'rates.*.remark' => 'nullable|string|max:255',
        ], [
            'rates.*.rate.numeric' => 'Rate must be a number.',
            'rates.*.rate.min'     => 'Rate cannot be less than 0. Enter 0 or leave it blank if you don\'t have the item.',
        ]);

        $rows = [];

        foreach ($rateRequest->lines as $line) {
            $rate = trim((string) $request->input("rates.{$line->id}.rate"));
            $remark = trim((string) $request->input("rates.{$line->id}.remark"));

            if ($rate === '') {
                if ($remark !== '') {
                    throw ValidationException::withMessages(["rates.{$line->id}.rate" => 'Enter the rate (0 if you don\'t have it), or clear the remark.']);
                }
                continue;
            }

            $rows[] = [
                'rate_request_line_id' => $line->id,
                'rate'                 => round($rate, 2),
                'remark'               => $remark !== '' ? $remark : null,
            ];
        }

        DB::transaction(function () use ($vendor, $rows) {
            $vendor->rates()->delete();
            $vendor->rates()->createMany($rows);
            $vendor->update(['submitted_at' => now()]);
        });

        $quoted = collect($rows)->where('rate', '>', 0)->count();

        return redirect()->route('vendor-rates', $token)->with('success', $quoted
            ? 'Thank you. Your rates for ' . $quoted . ' item(s) are saved. You can change them until ' . $rateRequest->deadline_at->format('d-m-Y h:i A') . '.'
            : 'Saved: you have not quoted any item.');
    }

    private function find($token)
    {
        return RateRequestVendor::where('token', $token)
            ->with('rateRequest.company', 'rateRequest.lines', 'rates')
            ->firstOrFail();
    }
}
