<?php

namespace App\Http\Controllers\Voucher;

use App\Http\Controllers\Controller;
use App\Models\Godown;
use App\Models\Group;
use App\Models\Item;
use App\Models\Ledger;
use App\Models\PurchaseOrder;
use App\Models\SalesOrder;
use App\Models\StockVoucher;
use App\Models\StockVoucherDocument;
use App\Models\StockVoucherLine;
use App\Models\User;
use App\Models\Voucher;
use App\Support\FinancialYear;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class StockVoucherController extends Controller
{
    /**
     * Every inventory voucher uses the same pages (Add / Edit form, Register, View).
     * Only these settings differ:
     *   label     -> shown in headings and field labels
     *   prefix    -> start of the voucher number, e.g. MIN/26-27/00001
     *   party     -> default groups whose ledgers can be picked as the Party (their sub-groups count too)
     *   direction -> in: the rows add stock to their godown; out: they take it away;
     *                transfer: each form row moves stock from one godown to another (no party)
     *
     * To add a new inventory voucher, add one line here: its routes (/type,
     * /type-register, ...) are made from this list in routes/web.php.
     */
    public const TYPES = [
        'material-inward'  => ['label' => 'Material Inward', 'prefix' => 'MIN', 'party' => ['Sundry Creditors', 'Cash-in-Hand', 'Bank Accounts'], 'direction' => 'in'],
        // Form: stock-voucher/material-outward (can be made against a Sales Order)
        'material-outward' => ['label' => 'Material Outward', 'prefix' => 'MOUT', 'party' => ['Sundry Debtors'], 'direction' => 'out'],
        // Form: stock-voucher/godown-transfer. Each form row is saved as two rows (transferRows):
        // quantity_out from the From godown, then quantity_in to the To godown (StockVoucher::transfers)
        'godown-transfer'  => ['label' => 'Godown Transfer', 'prefix' => 'GT', 'party' => [], 'direction' => 'transfer'],
    ];

    // Sales Orders a Material Outward can be made against (Completed / Cancelled: nothing more to send)
    private const OPEN_SO_STATUSES = ['Open', 'In Progress'];

    // Rows shown on one page of the register
    private const PER_PAGE = 50;

    /**
     * Purchase Orders a Material Inward can be made against: sent to the supplier, and not all of
     * their material has come yet. (Draft: not sent yet; Received / Cancelled: nothing more to come.)
     */
    private const OPEN_PO_STATUSES = ['Sent to Supplier', 'Partially Received'];

    // Register page: all vouchers of this type for the current company, with filters
    public function index(Request $request)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');
        $type = $this->type();
        $voucher = self::TYPES[$type];

        $query = $this->filteredVouchers($request, $type, $companyId);

        $vouchers = $query->paginate(self::PER_PAGE)->withQueryString();

        // Filter dropdowns
        $partyOptions = $this->parties($companyId, $voucher);
        $itemOptions = Item::where('company_id', $companyId)->orderBy('name')->get(['id', 'name']);

        return view('stock-voucher.list-stock-voucher', compact('user', 'type', 'voucher', 'vouchers', 'partyOptions', 'itemOptions'));
    }

    // Export to Excel: every row of every voucher that matches the register's filters, as a .csv file
    public function export(Request $request)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $type = $this->type();
        $voucher = self::TYPES[$type];

        $vouchers = $this->filteredVouchers($request, $type, session('company_id'))->get();

        // Godown Transfer: one line per item moved, with its From and To godown
        if ($voucher['direction'] == 'transfer') {
            return response()->streamDownload(function () use ($vouchers, $voucher) {
                $handle = fopen('php://output', 'w');
                fputcsv($handle, [
                    $voucher['label'] . ' No', 'Date', 'Challan / Bill No', 'Vehicle No', 'Item', 'Remark', 'From Godown', 'To Godown',
                    'Quantity', 'Unit', 'Narration', 'Status', 'Created By',
                ]);

                foreach ($vouchers as $entry) {
                    foreach ($entry->transfers() as $move) {
                        fputcsv($handle, [
                            $entry->voucher_no,
                            $entry->date->format('d-m-Y'),
                            $entry->reference_no,
                            $entry->vehicle_no,
                            $move->item->name,
                            $move->remark,
                            $move->from->name,
                            $move->to->name,
                            $move->quantity,
                            $move->item->unit->quantityUnit()->symbol,
                            $entry->narration,
                            $entry->status,
                            $entry->creator->name ?? '-',
                        ]);
                    }
                }

                fclose($handle);
            }, $type . '-register.csv', ['Content-Type' => 'text/csv']);
        }

        return response()->streamDownload(function () use ($vouchers, $voucher) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [
                $voucher['label'] . ' No', 'Date', 'Party', $voucher['direction'] == 'in' ? 'PO No' : 'SO No', 'Challan / Bill No', 'Vehicle No', 'Item', 'Specification', 'Remark', 'Godown',
                'Quantity', 'Excess (over PO)', 'Unit', 'Rate', 'Value', 'Narration', 'Status', 'Created By',
            ]);

            // One line in the file for each item row of each voucher
            foreach ($vouchers as $entry) {
                foreach ($entry->lines as $line) {
                    fputcsv($handle, [
                        $entry->voucher_no,
                        $entry->date->format('d-m-Y'),
                        $entry->party->name ?? '-',
                        $entry->purchaseOrder->purchase_order_no ?? $entry->salesOrder->order_no ?? '',
                        $entry->reference_no,
                        $entry->vehicle_no,
                        $line->item->name,
                        $line->specification,
                        $line->remark,
                        $line->godown->name,
                        (float) $line->quantity(),
                        (float) $line->excess_quantity,
                        $line->item->unit->quantityUnit()->symbol,
                        $line->rate,
                        $line->value,
                        $entry->narration,
                        $entry->status,
                        $entry->creator->name ?? '-',
                    ]);
                }
            }

            fclose($handle);
        }, $type . '-register.csv', ['Content-Type' => 'text/csv']);
    }

    // Add page: the form to create a new voucher of this type
    public function create()
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $type = $this->type();
        $voucher = self::TYPES[$type];

        // No saved voucher yet: the form (shared with the Edit page) starts empty, with one empty row
        $entry = null;
        $lines = [];

        // The number this voucher will get, shown in the No box
        $nextNo = $this->nextNumber(session('company_id'), $type);

        if ($voucher['direction'] == 'out') {
            return $this->outwardForm($user, $type, $voucher, null, $lines, $nextNo);
        }

        if ($voucher['direction'] == 'transfer') {
            return $this->transferForm($user, $type, $voucher, null, $lines, $nextNo);
        }

        // Back with an error: the PO that was picked
        $selectedPurchaseOrder = $this->selectedPurchaseOrder(session('company_id'), null);

        return view('stock-voucher.stock-voucher', array_merge(
            compact('user', 'type', 'voucher', 'entry', 'lines', 'nextNo', 'selectedPurchaseOrder'),
            $this->formOptions(session('company_id'), $voucher)
        ));
    }

    /**
     * The Material Outward form (stock-voucher/material-outward), Add ($entry null) or Edit page.
     *   $stock       : what each godown has of each item now. Edit page: this voucher's own rows are
     *                  added back (they are taken out again when it is saved).
     *   $salesOrders : open Sales Orders with what is left to send of each line (openSalesOrders)
     */
    private function outwardForm($user, $type, $voucher, ?StockVoucher $entry, array $lines, $nextNo = null)
    {
        $companyId = session('company_id');

        $stock = $this->stockByGodown($companyId, $entry);
        $salesOrders = array_values($this->openSalesOrders($companyId, $entry));

        return view('stock-voucher.material-outward', array_merge(
            compact('user', 'type', 'voucher', 'entry', 'lines', 'nextNo', 'stock', 'salesOrders'),
            $this->formOptions($companyId, $voucher)
        ));
    }

    /**
     * The Godown Transfer form (stock-voucher/godown-transfer), Add ($entry null) or Edit page.
     *   $stock: what each godown has of each item now (Edit page: without this voucher's own rows),
     *           shown under the From godown
     *   $lines: one row per item moved: item_id, from_godown_id, to_godown_id, quantity, remark
     */
    private function transferForm($user, $type, $voucher, ?StockVoucher $entry, array $lines, $nextNo = null)
    {
        $companyId = session('company_id');

        $stock = $this->stockByGodown($companyId, $entry);

        return view('stock-voucher.godown-transfer', array_merge(
            compact('user', 'type', 'voucher', 'entry', 'lines', 'nextNo', 'stock'),
            $this->formOptions($companyId, $voucher)
        ));
    }

    /**
     * Sales Orders a Material Outward can be made against, keyed by id:
     *   ['id', 'no', 'date', 'party_id', 'party', 'lines' => [['line_id', 'item_id', 'name', 'ordered', 'pending', 'unit', 'rate']]]
     * Open / In Progress orders of this and earlier financial years, with Goods lines (an item of the
     * Items master). Pending = line qty - the quantity_out of every outward row of that line; a line with
     * nothing left is left out, and an order with no line left too.
     * $except: the voucher being edited. Its own rows are not counted as sent, and its order is listed
     * whatever its status.
     */
    private function openSalesOrders($companyId, ?StockVoucher $except = null)
    {
        $keepId = $except?->sales_order_id;

        $orders = SalesOrder::where('company_id', $companyId)
            ->where(function ($query) use ($keepId) {
                $query->whereIn('status', self::OPEN_SO_STATUSES)
                    ->whereDate('order_date', '<=', FinancialYear::end()->format('Y-m-d'));

                if ($keepId) {
                    $query->orWhere('id', $keepId);
                }
            })
            ->with(['client', 'lines' => fn ($query) => $query->where('line_type', 'inventory')->whereNotNull('item_id')])
            ->orderBy('order_date')
            ->orderBy('id')
            ->get();

        // What has gone out for each line so far
        $sent = StockVoucherLine::whereIn('sales_order_line_id', $orders->pluck('lines')->flatten()->pluck('id'))
            ->when($except, fn ($query) => $query->where('stock_voucher_id', '!=', $except->id))
            ->groupBy('sales_order_line_id')
            ->selectRaw('sales_order_line_id, SUM(quantity_out) as quantity')
            ->pluck('quantity', 'sales_order_line_id');

        $result = [];

        foreach ($orders as $order) {
            $lines = [];

            foreach ($order->lines as $line) {
                $pending = round($line->qty - ($sent[$line->id] ?? 0), 4);

                if ($pending <= 0) {
                    continue;
                }

                $lines[] = [
                    'line_id'       => $line->id,
                    'item_id'       => $line->item_id,
                    'name'          => $line->name,
                    'specification' => $line->specification,
                    'ordered' => (float) $line->qty,
                    'pending' => (float) $pending,
                    'unit'    => $line->unit_name,
                    'rate'    => (float) $line->rate,
                ];
            }

            if ($lines) {
                $result[$order->id] = [
                    'id'       => $order->id,
                    'no'       => $order->order_no,
                    'date'     => $order->order_date->format('d-m-Y'),
                    'party_id' => $order->client_ledger_id,
                    'party'    => $order->client->name ?? '-',
                    'lines'    => $lines,
                ];
            }
        }

        return $result;
    }

    /**
     * The Sales Order picked on a Material Outward, checked: one of the open orders above, of the
     * picked party. Returns its pending lines keyed by line id (for lineRows), or [] without an order.
     */
    private function salesOrderLines(Request $request, $companyId, ?StockVoucher $entry)
    {
        if (!$request->sales_order_id) {
            return [];
        }

        $order = $this->openSalesOrders($companyId, $entry)[$request->sales_order_id] ?? null;

        if (!$order) {
            throw ValidationException::withMessages(['sales_order_id' => 'This sales order is not open, or nothing of it is left to send.']);
        }

        if ($order['party_id'] != $request->ledger_id) {
            throw ValidationException::withMessages(['ledger_id' => 'The party must be the sales order\'s party (' . $order['party'] . ').']);
        }

        return collect($order['lines'])->keyBy('line_id')->all();
    }

    /**
     * Material Outward: no godown can send more of an item than it has. Rows of the same item and
     * godown are added up. $entry (Edit page): its own saved rows don't count against the stock.
     */
    private function checkStock($companyId, array $rows, ?StockVoucher $entry)
    {
        $stock = $this->stockByGodown($companyId, $entry);
        $items = Item::where('company_id', $companyId)->with('unit.firstUnit', 'unit.secondUnit')->get()->keyBy('id');
        $godowns = Godown::where('company_id', $companyId)->pluck('name', 'id');

        $wanted = [];
        foreach ($rows as $row) {
            // Godown Transfer: its "in" rows (To godown) take nothing out
            if ($row['quantity_out'] <= 0) {
                continue;
            }

            $key = $row['item_id'] . '-' . $row['godown_id'];
            $wanted[$key] = ($wanted[$key] ?? 0) + $row['quantity_out'];
        }

        foreach ($wanted as $key => $quantity) {
            [$itemId, $godownId] = explode('-', $key);
            $available = $stock[$itemId][$godownId] ?? 0;

            if ($quantity > $available + 0.00001) {
                $item = $items[$itemId];
                throw ValidationException::withMessages([
                    'lines' => $godowns[$godownId] . ' has only ' . $item->unit->formatQuantity(max($available, 0)) . ' of ' . $item->name
                        . ', but ' . $item->unit->formatQuantity($quantity) . ' is going out.',
                ]);
            }
        }
    }


    /**
     * Current stock of every item in every godown: [item_id => [godown_id => quantity]].
     * Quantity = opening stock + everything that came in - everything that went out (all dates,
     * every inventory voucher), in the unit quantities are counted in (Pcs for "Box of 12 Pcs").
     * $except: a voucher whose own rows are left out (the one being edited).
     */
    private function stockByGodown($companyId, ?StockVoucher $except = null)
    {
        $stock = [];

        foreach ($this->stockMovements($companyId) as $key => $row) {
            [$itemId, $godownId] = explode('-', $key);
            $stock[$itemId][$godownId] = $row['closing'];
        }

        if ($except) {
            foreach ($except->lines()->get() as $line) {
                $stock[$line->item_id][$line->godown_id] = round(
                    ($stock[$line->item_id][$line->godown_id] ?? 0) - $line->quantity_in + $line->quantity_out, 4
                );
            }
        }

        return $stock;
    }

    /**
     * Every item / godown pair that has stock or a movement, keyed "item_id-godown_id":
     * ['opening' => ..., 'in' => ..., 'out' => ..., 'closing' => opening + in - out].
     * In / out are every inventory voucher row (all dates), in the unit quantities are counted in.
     */
    private function stockMovements($companyId)
    {
        $itemIds = Item::where('company_id', $companyId)->pluck('id');
        $rows = [];

        $openings = DB::table('item_openings')->whereIn('item_id', $itemIds)
            ->groupBy('item_id', 'godown_id')
            ->selectRaw('item_id, godown_id, SUM(quantity) as quantity')
            ->get();

        foreach ($openings as $row) {
            $rows[$row->item_id . '-' . $row->godown_id] = ['opening' => (float) $row->quantity, 'in' => 0.0, 'out' => 0.0];
        }

        $moved = DB::table('stock_voucher_lines')->whereIn('item_id', $itemIds)
            ->groupBy('item_id', 'godown_id')
            ->selectRaw('item_id, godown_id, SUM(quantity_in) as quantity_in, SUM(quantity_out) as quantity_out')
            ->get();

        foreach ($moved as $row) {
            $key = $row->item_id . '-' . $row->godown_id;
            $rows[$key] = ($rows[$key] ?? ['opening' => 0.0]) + ['in' => 0.0, 'out' => 0.0];
            $rows[$key]['in'] = (float) $row->quantity_in;
            $rows[$key]['out'] = (float) $row->quantity_out;
        }

        foreach ($rows as $key => $row) {
            $rows[$key]['closing'] = round($row['opening'] + $row['in'] - $row['out'], 4);
        }

        return $rows;
    }

    /**
     * Physical Stock: what the books say each godown has of each item (Opening + In - Out),
     * with a box per row to type what was really counted; the difference shows on screen.
     * FRONTEND ONLY for now: the counts are not saved.
     */
    public function physicalStock()
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $companyId = session('company_id');

        $items = Item::where('company_id', $companyId)->with('unit.firstUnit', 'unit.secondUnit', 'stockGroup')->get()->keyBy('id');
        $godowns = Godown::where('company_id', $companyId)->orderByDesc('is_primary')->orderBy('name')->get();
        $godownNames = $godowns->pluck('name', 'id');

        // One row per item / godown, sorted by item then godown
        $rows = collect($this->stockMovements($companyId))
            ->map(function ($row, $key) use ($items, $godownNames) {
                [$itemId, $godownId] = explode('-', $key);
                $item = $items[$itemId];

                return $row + [
                    'item'     => $item,
                    'godown_id'=> (int) $godownId,
                    'godown'   => $godownNames[$godownId] ?? '-',
                    'group'    => $item->stockGroup->name ?? 'Primary',
                ];
            })
            ->sortBy(fn ($row) => [mb_strtolower($row['item']->name), mb_strtolower($row['godown'])])
            ->values();

        $groups = $rows->pluck('group')->unique()->sort()->values();

        return view('stock-voucher.physical-stock', compact('user', 'rows', 'godowns', 'groups'));
    }

    // Save the new voucher
    public function store(Request $request)
    {
        $companyId = session('company_id');
        $type = $this->type();
        $voucher = self::TYPES[$type];

        $data = $this->voucherData($request, $companyId, $voucher);

        if ($voucher['direction'] == 'transfer') {
            $lines = $this->transferRows($request, $companyId);
        } else {
            $poLines = $voucher['direction'] == 'in' ? $this->purchaseOrderLines($request, $companyId, null) : [];
            $soLines = $voucher['direction'] == 'out' ? $this->salesOrderLines($request, $companyId, null) : [];
            $lines = $this->lineRows($request, $companyId, $voucher, $poLines, $soLines);
        }

        // Outward / Transfer: no godown can send more than it has
        if ($voucher['direction'] != 'in') {
            $this->checkStock($companyId, $lines, null);
        }

        $financialYear = Voucher::financialYear(Carbon::parse($request->date));

        // A new voucher goes into the financial year picked in the header
        if ($financialYear != FinancialYear::code()) {
            throw ValidationException::withMessages([
                'date' => 'The date must be in financial year ' . FinancialYear::label()
                    . ' (' . FinancialYear::start()->format('d-m-Y') . ' to ' . FinancialYear::end()->format('d-m-Y') . ').'
                    . ' To enter another year, change the year in the header.',
            ]);
        }

        // Voucher, its number and its rows are saved together: if one fails, nothing is saved
        $entry = DB::transaction(function () use ($request, $data, $lines, $type, $companyId, $financialYear) {
            $entry = self::createVoucher($companyId, $type, $financialYear, $data, $lines);

            $this->saveDocuments($request, $entry);

            // Its PO becomes Partially Received / Received; its Sales Order In Progress / Completed
            $this->refreshPurchaseOrderStatus($entry->purchase_order_id);
            $this->refreshSalesOrderStatus($entry->sales_order_id);

            return $entry;
        });

        return redirect()->route($type . '-register')
            ->with('success', $voucher['label'] . ' ' . $entry->voucher_no . ' saved successfully.');
    }

    /**
     * Save a new inventory voucher with its number and rows. Call inside a DB transaction: lockForUpdate
     * makes a second user saving at the same moment wait, so both can't get the same number.
     * Used by store() and by a Payment that makes its Material Inward (VoucherController).
     */
    public static function createVoucher($companyId, $type, $financialYear, array $data, array $lines)
    {
        $serial = StockVoucher::where('company_id', $companyId)
            ->where('type', $type)
            ->where('financial_year', $financialYear)
            ->lockForUpdate()
            ->max('serial') + 1;

        $entry = StockVoucher::create(array_merge($data, [
            'company_id'     => $companyId,
            'type'           => $type,
            'financial_year' => $financialYear,
            'serial'         => $serial,
            // e.g. MIN/26-27/00001
            'voucher_no'     => self::voucherNumber($type, $financialYear, $serial),
            'created_by'     => session('user_id'),
        ]));

        $entry->lines()->createMany($lines);

        return $entry;
    }

    /**
     * A Material Inward typed on a Payment form ("material not received in a Material Inward yet"):
     * its Party (inward_ledger_id), Challan / Bill No (inward_reference_no), Vehicle No (inward_vehicle_no)
     * and item rows (lines[i][...]), checked with the same rules as the Material Inward form.
     * Returns ['data' => columns of the voucher, 'lines' => its rows] for createVoucher.
     * Its date is the payment's; it is not against a Purchase Order.
     */
    public function inwardFromVoucher(Request $request, $companyId, $date, $narration)
    {
        $voucher = self::TYPES['material-inward'];
        $partyIds = $this->parties($companyId, $voucher)->pluck('id')->all();

        $request->validate([
            'inward_ledger_id'    => ['required', Rule::in($partyIds)],
            'inward_reference_no' => 'nullable|string|max:100',
            'inward_vehicle_no'   => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 \-]+$/'],
        ], [
            'inward_ledger_id.required' => 'Please select the party the material came from.',
            'inward_ledger_id.in'       => 'This ledger can\'t be the party of a Material Inward.',
            'inward_vehicle_no.regex'   => 'Vehicle No can have only letters, digits, spaces and dashes (e.g. UP32 AB 1234).',
        ]);

        return [
            'data' => [
                'date'         => $date,
                'ledger_id'    => $request->inward_ledger_id,
                'reference_no' => $request->inward_reference_no,
                'vehicle_no'   => $request->inward_vehicle_no ? mb_strtoupper(preg_replace('/\s+/', ' ', trim($request->inward_vehicle_no))) : null,
                'narration'    => $narration,
            ],
            'lines' => $this->lineRows($request, $companyId, $voucher),
        ];
    }

    // The Material Inward form's dropdowns (Party, Item, Godown), for the one on a Payment form
    public function inwardOptions($companyId)
    {
        return $this->formOptions($companyId, self::TYPES['material-inward']);
    }

    // View page: every detail of one voucher, with its rows
    public function show($id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $type = $this->type();
        $voucher = self::TYPES[$type];

        $entry = $this->findVoucher($id)->load('party', 'purchaseOrder', 'salesOrder', 'paidBy', 'lines.item.unit.firstUnit', 'lines.item.unit.secondUnit', 'lines.godown', 'documents', 'creator', 'verifier');

        return view('stock-voucher.show-stock-voucher', compact('user', 'type', 'voucher', 'entry'));
    }

    // Edit page: the form to edit an existing voucher
    public function edit($id)
    {
        $user = User::find(session('user_id'));

        if (!$user) {
            return redirect()->route('login');
        }

        $type = $this->type();
        $voucher = self::TYPES[$type];

        $entry = $this->findVoucher($id)->load('lines', 'documents');

        if ($entry->isVerified()) {
            return redirect()->route($type . '-register')->with('error', $this->lockedMessage($entry));
        }

        // Godown Transfer: each saved out / in pair back as one form row
        if ($voucher['direction'] == 'transfer') {
            $lines = $entry->transfers()->map(fn ($move) => [
                'item_id'        => $move->item_id,
                'from_godown_id' => $move->from_godown_id,
                'to_godown_id'   => $move->to_godown_id,
                'quantity'       => $move->quantity,
                'remark'         => $move->remark,
            ])->all();

            return $this->transferForm($user, $type, $voucher, $entry, $lines);
        }

        // Saved rows for the form. (float) drops the extra zeros: 10.0000 -> 10
        $lines = $entry->lines->map(function ($line) {
            return [
                'item_id'                => $line->item_id,
                'specification'          => $line->specification,
                'remark'                 => $line->remark,
                'purchase_order_line_id' => $line->purchase_order_line_id,
                'sales_order_line_id'    => $line->sales_order_line_id,
                'godown_id'              => $line->godown_id,
                'quantity'               => (float) $line->quantity(),
                'rate'                   => (float) $line->rate,
            ];
        })->all();

        if ($voucher['direction'] == 'out') {
            return $this->outwardForm($user, $type, $voucher, $entry, $lines);
        }

        $selectedPurchaseOrder = $this->selectedPurchaseOrder(session('company_id'), $entry);

        return view('stock-voucher.stock-voucher', array_merge(
            compact('user', 'type', 'voucher', 'entry', 'lines', 'selectedPurchaseOrder'),
            $this->formOptions(session('company_id'), $voucher)
        ));
    }

    // Save changes to an existing voucher
    public function update(Request $request, $id)
    {
        $companyId = session('company_id');
        $type = $this->type();
        $voucher = self::TYPES[$type];

        $entry = $this->findVoucher($id);

        if ($entry->isVerified()) {
            return redirect()->route($type . '-register')->with('error', $this->lockedMessage($entry));
        }

        $data = $this->voucherData($request, $companyId, $voucher);

        if ($voucher['direction'] == 'transfer') {
            $lines = $this->transferRows($request, $companyId);
        } else {
            $poLines = $voucher['direction'] == 'in' ? $this->purchaseOrderLines($request, $companyId, $entry) : [];
            $soLines = $voucher['direction'] == 'out' ? $this->salesOrderLines($request, $companyId, $entry) : [];
            $lines = $this->lineRows($request, $companyId, $voucher, $poLines, $soLines);
        }

        // Outward / Transfer: no godown can send more than it has (this voucher's old rows not counted)
        if ($voucher['direction'] != 'in') {
            $this->checkStock($companyId, $lines, $entry);
        }

        // The voucher number has the financial year in it, so the date can't move to another year
        if (Voucher::financialYear(Carbon::parse($request->date)) != $entry->financial_year) {
            throw ValidationException::withMessages([
                'date' => 'The date must stay in financial year ' . $entry->financial_year . ' (' . $entry->voucher_no . ').',
            ]);
        }

        // Documents ticked "Remove" on the form
        $removed = $entry->documents()->whereIn('id', (array) $request->input('remove_documents', []))->get();

        // Old rows are replaced by the ones in the form, together with the voucher
        DB::transaction(function () use ($request, $entry, $data, $lines, $removed) {
            $oldPurchaseOrderId = $entry->purchase_order_id;
            $oldSalesOrderId = $entry->sales_order_id;

            $entry->update(array_merge($data, ['updated_by' => session('user_id')]));

            $entry->lines()->delete();
            $entry->lines()->createMany($lines);

            $entry->documents()->whereIn('id', $removed->pluck('id'))->delete();
            $this->saveDocuments($request, $entry);

            // The order's status again: the one it was against before, and the one it is against now
            $this->refreshPurchaseOrderStatus($oldPurchaseOrderId);
            $this->refreshSalesOrderStatus($oldSalesOrderId);

            if ($entry->purchase_order_id != $oldPurchaseOrderId) {
                $this->refreshPurchaseOrderStatus($entry->purchase_order_id);
            }

            if ($entry->sales_order_id != $oldSalesOrderId) {
                $this->refreshSalesOrderStatus($entry->sales_order_id);
            }
        });

        // Files go only after the rows are really gone
        Storage::disk('local')->delete($removed->pluck('path')->all());

        return redirect()->route($type . '-register')
            ->with('success', $voucher['label'] . ' ' . $entry->voucher_no . ' updated successfully.');
    }

    // Delete a voucher (its rows and document rows go with it: onDelete cascade), then its files
    public function destroy($id)
    {
        $type = $this->type();

        $entry = $this->findVoucher($id);

        if ($entry->isVerified()) {
            return redirect()->route($type . '-register')->with('error', $this->lockedMessage($entry));
        }

        // Its purchase is booked on a Payment: that voucher points to it
        if ($paidBy = $entry->paidBy()->first()) {
            return redirect()->route($type . '-register')->with('error', $entry->voucher_no . ' is linked to ' . $paidBy->voucher_no
                . ', so it can\'t be deleted. Edit ' . $paidBy->voucher_no . ' first.');
        }

        $paths = $entry->documents()->pluck('path')->all();

        DB::transaction(function () use ($entry) {
            $entry->delete();

            // Its material is not received / sent any more: the PO / Sales Order status goes back
            $this->refreshPurchaseOrderStatus($entry->purchase_order_id);
            $this->refreshSalesOrderStatus($entry->sales_order_id);
        });

        Storage::disk('local')->delete($paths);

        return redirect()->route($type . '-register')
            ->with('success', self::TYPES[$type]['label'] . ' ' . $entry->voucher_no . ' deleted successfully.');
    }

    // Verify a voucher, or unverify it again. A verified voucher can't be edited or deleted.
    public function verify($id)
    {
        $entry = $this->findVoucher($id);

        if ($entry->isVerified()) {
            $entry->update(['status' => 'Not Verified', 'verified_by' => null, 'verified_at' => null]);
            $message = $entry->voucher_no . ' is not verified any more.';
        } else {
            $entry->update(['status' => 'Verified', 'verified_by' => session('user_id'), 'verified_at' => now()]);
            $message = $entry->voucher_no . ' verified.';
        }

        return back()->with('success', $message);
    }

    // Open one document. Files are on the private disk, so they can only be reached through here,
    // and only for a voucher of the current company and type.
    public function document($id)
    {
        if (!User::find(session('user_id'))) {
            return redirect()->route('login');
        }

        $document = StockVoucherDocument::whereHas('stockVoucher', function ($query) {
            $query->where('company_id', session('company_id'))->where('type', $this->type());
        })->findOrFail($id);

        return Storage::disk('local')->response($document->path, $document->original_name);
    }

    // Store the uploaded documents of a voucher: storage/app/private/stock-vouchers/{company}/{voucher}/
    private function saveDocuments(Request $request, StockVoucher $entry)
    {
        foreach ($request->file('documents', []) as $file) {
            $entry->documents()->create([
                'path'          => $file->store("stock-vouchers/{$entry->company_id}/{$entry->id}", 'local'),
                'original_name' => $file->getClientOriginalName(),
                'size'          => $file->getSize(),
            ]);
        }
    }

    // The voucher type of the current page (material-inward, ...): set on each route in routes/web.php
    private function type()
    {
        return request()->route('type');
    }

    // One voucher of the current company and the current type (404 for anything else)
    private function findVoucher($id)
    {
        return StockVoucher::where('company_id', session('company_id'))
            ->where('type', $this->type())
            ->findOrFail($id);
    }

    private function lockedMessage(StockVoucher $entry)
    {
        return $entry->voucher_no . ' is verified. Unverify it first to edit or delete it.';
    }

    // Ledgers that can be picked as this voucher type's Party
    private function parties($companyId, $voucher)
    {
        return Ledger::where('company_id', $companyId)
            ->whereIn('group_id', Group::idsUnder($companyId, $voucher['party']))
            ->orderBy('name')
            ->get();
    }

    // The dropdown lists of the Add / Edit form
    private function formOptions($companyId, $voucher)
    {
        return [
            // Godown Transfer has no party
            'parties' => $voucher['party'] ? $this->parties($companyId, $voucher) : collect(),
            // With their unit, for the "Quantity (Kg)" label and decimal check of each row
            'items'   => Item::where('company_id', $companyId)->with('unit.firstUnit', 'unit.secondUnit')->orderBy('name')->get(),
            // Main Location first: a new row starts with it
            'godowns' => Godown::where('company_id', $companyId)->orderByDesc('is_primary')->orderBy('name')->get(),
        ];
    }

    /**
     * The register's list with its filters applied, newest first.
     * Used by both the register page and Export to Excel, so they always match.
     */
    private function filteredVouchers(Request $request, $type, $companyId)
    {
        return StockVoucher::where('company_id', $companyId)
            ->where('type', $type)
            // Only the financial year picked in the header
            ->where('financial_year', FinancialYear::code())
            ->with('party', 'purchaseOrder', 'salesOrder', 'paidBy', 'creator', 'lines.item.unit.firstUnit', 'lines.item.unit.secondUnit', 'lines.godown')
            ->when($request->voucher_no, function ($query, $voucherNo) {
                $query->where('voucher_no', 'like', "%{$voucherNo}%");
            })
            ->when($request->party, function ($query, $ledgerId) {
                $query->where('ledger_id', $ledgerId);
            })
            // A voucher shows up when any of its rows has this item
            ->when($request->item, function ($query, $itemId) {
                $query->whereHas('lines', function ($query) use ($itemId) {
                    $query->where('item_id', $itemId);
                });
            })
            ->when($request->status, function ($query, $status) {
                $query->where('status', $status);
            })
            ->when($request->from, function ($query, $from) {
                $query->whereDate('date', '>=', $from);
            })
            ->when($request->to, function ($query, $to) {
                $query->whereDate('date', '<=', $to);
            })
            ->orderByDesc('date')
            ->orderByDesc('id');
    }

    // Check the voucher's own fields and return the values to save (used by both store and update)
    private function voucherData(Request $request, $companyId, $voucher)
    {
        // Godown Transfer has no party: none is taken from the form
        $hasParty = !empty($voucher['party']);
        $partyIds = $hasParty ? $this->parties($companyId, $voucher)->pluck('id')->all() : [];

        $request->validate([
            'date'         => 'required|date',
           // Required: must be one this voucher type allows
            'ledger_id'    => $hasParty ? ['required', Rule::in($partyIds)] : 'nullable',
            // Optional: checked against the party's pending POs in purchaseOrderLines()
            'purchase_order_id' => 'nullable|integer',
            // Material Outward, optional: checked in salesOrderLines()
            'sales_order_id' => 'nullable|integer',
            'reference_no' => 'nullable|string|max:100',
            // Letters, digits, spaces and dashes, e.g. UP32 AB 1234
            'vehicle_no'   => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 \-]+$/'],
            'narration'    => 'nullable|string|max:1000',
            'documents'    => 'nullable|array|max:10',
            // 1 MB, to keep storage small. Photos are made smaller in the browser before upload
            // (data-compress on the form's file input), so only a big PDF should hit this.
            'documents.*'  => 'file|mimes:jpg,jpeg,png,webp,pdf|max:1024',
        ], [
            'documents.max'      => 'You can attach up to 10 documents at a time.',
            'documents.*.mimes'  => 'Documents must be images (jpg, png, webp) or PDF.',
            'documents.*.max'    => 'Each document must be 1 MB or smaller.',
            'documents.*.file'   => 'A document could not be uploaded. Each one must be 1 MB or smaller.',
            'vehicle_no.regex' => 'Vehicle No can have only letters, digits, spaces and dashes (e.g. UP32 AB 1234).',
            'ledger_id.in' => 'This ledger can\'t be used as the party here.',
            'ledger_id.required' => 'Please select the party.',
        ]);

        return [
            'date'              => $request->date,
            'ledger_id'         => $hasParty ? $request->ledger_id : null,
            'purchase_order_id' => $voucher['direction'] == 'in' ? ($request->purchase_order_id ?: null) : null,
            'sales_order_id'    => $voucher['direction'] == 'out' ? ($request->sales_order_id ?: null) : null,
            'reference_no'      => $request->reference_no,
            // In capitals, with single spaces: "up32  ab 1234" -> "UP32 AB 1234"
            'vehicle_no'        => $request->vehicle_no ? mb_strtoupper(preg_replace('/\s+/', ' ', trim($request->vehicle_no))) : null,
            'narration'         => $request->narration,
        ];
    }

    /**
     * Check the item rows of the form and return the rows to save.
     * A row left fully empty is skipped; at least one row is needed. In a filled row the
     * Item, Godown and Quantity are needed; Rate can be left empty (0).
     * The quantity goes into quantity_in or quantity_out, by the voucher type's direction.
     * Value = Quantity x Rate, worked out here, not taken from the form.
     * $poLines: the picked PO's pending lines (purchaseOrderLines). A row from the PO must keep the
     * PO line's item. More than is pending on a PO line can come: the extra is saved as excess_quantity.
     * $soLines: Material Outward, the picked Sales Order's pending lines (salesOrderLines). A row from
     * the order must keep the order line's item.
     */
    private function lineRows(Request $request, $companyId, $voucher, array $poLines = [], array $soLines = [])
    {
        $items = Item::where('company_id', $companyId)->with('unit.secondUnit')->get()->keyBy('id');
        $godownIds = Godown::where('company_id', $companyId)->pluck('id')->all();

        $errors = [];
        $rows = [];
        // The rows of each PO line on this voucher (their keys in $rows), for the excess
        $poRows = [];

        foreach ((array) $request->input('lines', []) as $i => $row) {
            $itemId = trim($row['item_id'] ?? '');
            $godownId = trim($row['godown_id'] ?? '');
            $quantity = trim($row['quantity'] ?? '');
            $rate = trim($row['rate'] ?? '');
            $specification = trim($row['specification'] ?? '');
            $remark = trim($row['remark'] ?? '');
            // Without a PO picked, no row is linked to a PO line
            $poLineId = $poLines ? trim($row['purchase_order_line_id'] ?? '') : '';
            // The same for a Sales Order line
            $soLineId = $soLines ? trim($row['sales_order_line_id'] ?? '') : '';

            // Fully empty row (the godown alone starts filled with Main Location): skip it
            if ($itemId === '' && $quantity === '' && $rate === '' && $specification === '' && $remark === '') {
                continue;
            }

            if (mb_strlen($specification) > 1000) {
                $errors["lines.$i.specification"] = 'Specification can be at most 1000 characters.';
            }

            if (mb_strlen($remark) > 500) {
                $errors["lines.$i.remark"] = 'Remark can be at most 500 characters.';
            }

            if ($poLineId !== '') {
                if (!isset($poLines[$poLineId])) {
                    $errors["lines.$i.item_id"] = 'This row is not on the picked purchase order, or nothing of it is left to receive.';
                    continue;
                }

                if ($poLines[$poLineId]['item_id'] != $itemId) {
                    $errors["lines.$i.item_id"] = 'This row is for ' . $poLines[$poLineId]['name'] . ' on the purchase order.';
                    continue;
                }
            }

            if ($soLineId !== '') {
                if (!isset($soLines[$soLineId])) {
                    $errors["lines.$i.item_id"] = 'This row is not on the picked sales order, or nothing of it is left to send.';
                    continue;
                }

                if ($soLines[$soLineId]['item_id'] != $itemId) {
                    $errors["lines.$i.item_id"] = 'This row is for ' . $soLines[$soLineId]['name'] . ' on the sales order.';
                    continue;
                }
            }

            $item = $items->get($itemId);

            if (!$item) {
                $errors["lines.$i.item_id"] = 'Please select the item.';
            }

            if (!in_array($godownId, $godownIds)) {
                $errors["lines.$i.godown_id"] = 'Please select the godown.';
            }

            if (!is_numeric($quantity) || $quantity <= 0) {
                $errors["lines.$i.quantity"] = 'Quantity must be more than 0.';
            } elseif ($quantity > 99999999999) {
                // The biggest quantity the column can hold
                $errors["lines.$i.quantity"] = 'Quantity is too big.';
            } elseif ($item) {
                // The unit the quantity is typed in: Kg for Kg, Pcs for "Box of 12 Pcs"
                $quantityUnit = $item->unit->quantityUnit();

                if (round($quantity, $quantityUnit->decimals) != $quantity) {
                    $errors["lines.$i.quantity"] = $quantityUnit->symbol . ' allows only ' . $quantityUnit->decimals . ' digit(s) after the point.';
                }
            }

            if ($rate !== '' && (!is_numeric($rate) || $rate < 0)) {
                $errors["lines.$i.rate"] = 'Rate must be 0 or more.';
            }

            // Stop here for this row if anything is wrong with it
            if (array_intersect_key($errors, array_flip(["lines.$i.item_id", "lines.$i.godown_id", "lines.$i.quantity", "lines.$i.rate", "lines.$i.specification", "lines.$i.remark"]))) {
                continue;
            }

            if ($poLineId !== '') {
                // The row's place in $rows (it is added below)
                $poRows[$poLineId][] = count($rows);
            }

            $rate = $rate === '' ? 0 : round($rate, 2);

            // A row from the PO / Sales Order is at the order's rate, whatever the form sent
            if ($poLineId !== '') {
                $rate = round($poLines[$poLineId]['rate'], 2);
            } elseif ($soLineId !== '') {
                $rate = round($soLines[$soLineId]['rate'], 2);
            }
            $value = round($quantity * $rate, 2);

            // 9999999999999.99 is the biggest amount the columns can hold
            if ($value > 9999999999999.99) {
                $errors["lines.$i.rate"] = 'Quantity x Rate is too big.';
                continue;
            }

            $rows[] = [
                'purchase_order_line_id' => $poLineId !== '' ? $poLineId : null,
                'sales_order_line_id'    => $soLineId !== '' ? $soLineId : null,
                'item_id'                => $itemId,
                'specification'          => $specification !== '' ? $specification : null,
                'remark'                 => $remark !== '' ? $remark : null,
                'godown_id'              => $godownId,
                'quantity_in'            => $voucher['direction'] == 'in' ? $quantity : 0,
                'quantity_out'           => $voucher['direction'] == 'out' ? $quantity : 0,
                'excess_quantity'        => 0,
                'rate'                   => $rate,
                'value'                  => $value,
            ];
        }

        /**
         * More than is left on a PO line is allowed: all of it goes into stock, and the part above
         * the pending quantity is marked as Excess. One PO line can be on two rows (two godowns):
         * the pending quantity is used up row by row, from the top, and the rest is excess.
         */
        foreach ($poRows as $poLineId => $keys) {
            $left = $poLines[$poLineId]['pending'];

            foreach ($keys as $key) {
                $quantity = (float) $rows[$key]['quantity_in'];
                $withinPo = min($quantity, max($left, 0));
                $left -= $withinPo;

                $rows[$key]['excess_quantity'] = round($quantity - $withinPo, 4);
            }
        }

        if (!$errors && !$rows) {
            $errors['lines'] = 'Add at least one item.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    /**
     * Godown Transfer: check the form's rows (lines[i][item_id|from_godown_id|to_godown_id|quantity|remark])
     * and return the rows to save. A fully empty row is skipped; at least one row is needed.
     * Each form row becomes two rows, in this order (StockVoucher::transfers pairs them back up):
     *   quantity_out from the From godown, then quantity_in to the To godown.
     * No rate / value: stock only moves inside the company.
     */
    private function transferRows(Request $request, $companyId)
    {
        $items = Item::where('company_id', $companyId)->with('unit.firstUnit', 'unit.secondUnit')->get()->keyBy('id');
        $godownIds = Godown::where('company_id', $companyId)->pluck('id')->all();

        $errors = [];
        $rows = [];

        foreach ((array) $request->input('lines', []) as $i => $row) {
            $itemId = trim($row['item_id'] ?? '');
            $fromId = trim($row['from_godown_id'] ?? '');
            $toId = trim($row['to_godown_id'] ?? '');
            $quantity = trim($row['quantity'] ?? '');
            $remark = trim($row['remark'] ?? '');

            // Fully empty row (the From godown alone starts filled with Main Location): skip it
            if ($itemId === '' && $quantity === '' && $remark === '' && $toId === '') {
                continue;
            }

            $rowErrors = [];
            $item = $items->get($itemId);

            if (!$item) {
                $rowErrors["lines.$i.item_id"] = 'Please select the item.';
            }

            if (!in_array($fromId, $godownIds)) {
                $rowErrors["lines.$i.from_godown_id"] = 'Please select the godown it goes from.';
            }

            if (!in_array($toId, $godownIds)) {
                $rowErrors["lines.$i.to_godown_id"] = 'Please select the godown it goes to.';
            } elseif ($toId == $fromId) {
                $rowErrors["lines.$i.to_godown_id"] = 'From and To godown can\'t be the same.';
            }

            if (!is_numeric($quantity) || $quantity <= 0) {
                $rowErrors["lines.$i.quantity"] = 'Quantity must be more than 0.';
            } elseif ($quantity > 99999999999) {
                $rowErrors["lines.$i.quantity"] = 'Quantity is too big.';
            } elseif ($item) {
                // The unit the quantity is typed in: Kg for Kg, Pcs for "Box of 12 Pcs"
                $quantityUnit = $item->unit->quantityUnit();

                if (round($quantity, $quantityUnit->decimals) != $quantity) {
                    $rowErrors["lines.$i.quantity"] = $quantityUnit->symbol . ' allows only ' . $quantityUnit->decimals . ' digit(s) after the point.';
                }
            }

            if (mb_strlen($remark) > 500) {
                $rowErrors["lines.$i.remark"] = 'Remark can be at most 500 characters.';
            }

            if ($rowErrors) {
                $errors += $rowErrors;
                continue;
            }

            $common = [
                'purchase_order_line_id' => null,
                'sales_order_line_id'    => null,
                'item_id'                => $itemId,
                'specification'          => null,
                'remark'                 => $remark !== '' ? $remark : null,
                'excess_quantity'        => 0,
                'rate'                   => 0,
                'value'                  => 0,
            ];

            $rows[] = $common + ['godown_id' => $fromId, 'quantity_in' => 0, 'quantity_out' => $quantity];
            $rows[] = $common + ['godown_id' => $toId, 'quantity_in' => $quantity, 'quantity_out' => 0];
        }

        if (!$errors && !$rows) {
            $errors['lines'] = 'Add at least one item.';
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $rows;
    }

    /**
     * Material Inward form, after a Party is picked (AJAX): that party's Purchase Orders that still
     * have material to come, with their pending lines, as JSON for the PO dropdown.
     *   ?ledger_id=  the party
     *   ?except=     Edit page: this voucher's id. Its own rows are not counted as received (else they
     *                would count twice), and its PO is listed even if it is Received now.
     */
    public function pendingPos(Request $request)
    {
        if (!User::find(session('user_id'))) {
            return response()->json([], 401);
        }

        $companyId = session('company_id');

        if (!$request->ledger_id) {
            return response()->json([]);
        }

        $except = $request->except
            ? StockVoucher::where('company_id', $companyId)->where('type', 'material-inward')->find($request->except)
            : null;

        return response()->json(array_values($this->pendingPurchaseOrders($companyId, $request->ledger_id, $except)));
    }

    /**
     * A party's Purchase Orders that still have material to come, keyed by PO id:
     *   ['id', 'no', 'date', 'lines' => [line id => ['line_id', 'item_id', 'name', 'specification',
     *    'ordered', 'pending', 'unit', 'rate']]]
     * Pending = PO line qty - the quantity_in of every inward row of that line. Only Goods lines
     * (an item of the Items master); a line with nothing pending is left out, and a PO with no line left too.
     * $except: the voucher being edited (see pendingPos).
     */
    private function pendingPurchaseOrders($companyId, $ledgerId, ?StockVoucher $except = null)
    {
        $keepId = $except?->purchase_order_id;

        $orders = PurchaseOrder::where('company_id', $companyId)
            ->where('client_ledger_id', $ledgerId)
            ->where(function ($query) use ($keepId) {
                // Open POs of this and earlier financial years (a PO of March can get its material
                // in April), not of a later year than the one picked in the header
                $query->whereIn('status', self::OPEN_PO_STATUSES)
                    ->whereDate('po_date', '<=', FinancialYear::end()->format('Y-m-d'));

                // Edit page: the voucher's own PO, whatever its status
                if ($keepId) {
                    $query->orWhere('id', $keepId);
                }
            })
            ->with(['lines' => fn ($query) => $query->where('line_type', 'inventory')->whereNotNull('item_id')])
            ->orderBy('po_date')
            ->orderBy('id')
            ->get();

        // What has come in for each line so far
        $received = StockVoucherLine::whereIn('purchase_order_line_id', $orders->pluck('lines')->flatten()->pluck('id'))
            ->when($except, fn ($query) => $query->where('stock_voucher_id', '!=', $except->id))
            ->groupBy('purchase_order_line_id')
            ->selectRaw('purchase_order_line_id, SUM(quantity_in) as quantity')
            ->pluck('quantity', 'purchase_order_line_id');

        $result = [];

        foreach ($orders as $order) {
            $lines = [];

            foreach ($order->lines as $line) {
                // Below 0 when more came than ordered (Excess): nothing pending either way
                $pending = round($line->qty - ($received[$line->id] ?? 0), 4);

                if ($pending <= 0) {
                    continue;
                }

                $lines[$line->id] = [
                    'line_id'       => $line->id,
                    'item_id'       => $line->item_id,
                    'name'          => $line->name,
                    'specification' => $line->specification,
                    'ordered'       => (float) $line->qty,
                    'pending'       => (float) $pending,
                    'unit'          => $line->unit_name,
                    'rate'          => (float) $line->rate,
                ];
            }

            if ($lines) {
                $result[$order->id] = [
                    'id'    => $order->id,
                    'no'    => $order->purchase_order_no,
                    'date'  => $order->po_date->format('d-m-Y'),
                    // A list (not keyed) in the JSON, in the PO's own order
                    'lines' => array_values($lines),
                ];
            }
        }

        return $result;
    }

    /**
     * The Purchase Order picked on the form, checked: it must be one of the party's POs that still has
     * material to come. Returns its pending lines keyed by line id (for lineRows), or [] without a PO.
     */
    private function purchaseOrderLines(Request $request, $companyId, ?StockVoucher $entry)
    {
        if (!$request->purchase_order_id) {
            return [];
        }

        if (!$request->ledger_id) {
            throw ValidationException::withMessages(['purchase_order_id' => 'Pick the party of the purchase order first.']);
        }

        $orders = $this->pendingPurchaseOrders($companyId, $request->ledger_id, $entry);
        $order = $orders[$request->purchase_order_id] ?? null;

        if (!$order) {
            throw ValidationException::withMessages([
                'purchase_order_id' => 'This purchase order is not of this party, or all of its material has already come.',
            ]);
        }

        return collect($order['lines'])->keyBy('line_id')->all();
    }

    /**
     * A PO's status from what has come in against it:
     *   everything -> Received, some -> Partially Received,
     *   nothing (e.g. its inward was deleted) -> back to Sent to Supplier.
     * A Cancelled PO stays Cancelled.
     */
    private function refreshPurchaseOrderStatus($purchaseOrderId)
    {
        if (!$purchaseOrderId) {
            return;
        }

        $order = PurchaseOrder::with(['lines' => fn ($query) => $query->where('line_type', 'inventory')->whereNotNull('item_id')])
            ->find($purchaseOrderId);

        if (!$order || $order->status == 'Cancelled') {
            return;
        }

        $received = StockVoucherLine::whereIn('purchase_order_line_id', $order->lines->pluck('id'))
            ->groupBy('purchase_order_line_id')
            ->selectRaw('purchase_order_line_id, SUM(quantity_in) as quantity')
            ->pluck('quantity', 'purchase_order_line_id');

        $anything = $received->sum() > 0;
        $everything = $order->lines->isNotEmpty()
            && $order->lines->every(fn ($line) => round($received[$line->id] ?? 0, 4) >= round($line->qty, 4));

        if ($everything) {
            $status = 'Received';
        } elseif ($anything) {
            $status = 'Partially Received';
        } elseif (in_array($order->status, ['Partially Received', 'Received'])) {
            $status = 'Sent to Supplier';
        } else {
            $status = $order->status;
        }

        if ($status != $order->status) {
            $order->update(['status' => $status]);
        }
    }

    /**
     * A Sales Order's status from what has gone out against it (its Goods lines only):
     *   everything -> Completed, some -> In Progress,
     *   nothing (e.g. its outward was deleted) -> back to Open.
     * A Cancelled order stays Cancelled.
     */
    private function refreshSalesOrderStatus($salesOrderId)
    {
        if (!$salesOrderId) {
            return;
        }

        $order = SalesOrder::with(['lines' => fn ($query) => $query->where('line_type', 'inventory')->whereNotNull('item_id')])
            ->find($salesOrderId);

        if (!$order || $order->status == 'Cancelled' || $order->lines->isEmpty()) {
            return;
        }

        $sent = StockVoucherLine::whereIn('sales_order_line_id', $order->lines->pluck('id'))
            ->groupBy('sales_order_line_id')
            ->selectRaw('sales_order_line_id, SUM(quantity_out) as quantity')
            ->pluck('quantity', 'sales_order_line_id');

        $anything = $sent->sum() > 0;
        $everything = $order->lines->every(fn ($line) => round($sent[$line->id] ?? 0, 4) >= round($line->qty, 4));

        if ($everything) {
            $status = 'Completed';
        } elseif ($anything) {
            $status = 'In Progress';
        } elseif (in_array($order->status, ['In Progress', 'Completed'])) {
            $status = 'Open';
        } else {
            $status = $order->status;
        }

        if ($status != $order->status) {
            $order->update(['status' => $status]);
        }
    }

    // The PO shown picked when the form opens: the one sent back with an error, else the saved one (Edit)
    private function selectedPurchaseOrder($companyId, ?StockVoucher $entry)
    {
        $id = old('purchase_order_id', $entry?->purchase_order_id);

        return $id ? PurchaseOrder::where('company_id', $companyId)->find($id) : null;
    }

    // A voucher number: prefix / year / serial with 5 digits, e.g. Sl/26-27/00001
    private static function voucherNumber($type, $financialYear, $serial)
    {
        return self::TYPES[$type]['prefix'] . '/' . $financialYear . '/' . str_pad($serial, 5, '0', STR_PAD_LEFT);
    }

    /**
     * The number the next voucher of this type will get, in the financial year picked in the header.
     * Only shown on the Add page: the real number is given on save, so if someone else
     * saves one first, this voucher gets the number after it.
     */
    private function nextNumber($companyId, $type)
    {
        $financialYear = FinancialYear::code();

        $serial = StockVoucher::where('company_id', $companyId)
            ->where('type', $type)
            ->where('financial_year', $financialYear)
            ->max('serial') + 1;

        return self::voucherNumber($type, $financialYear, $serial);
    }
}
