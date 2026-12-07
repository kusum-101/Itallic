<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

class Company extends Model
{
    protected $guarded = [];

    /**
     * A GST No.: 2-digit state code, the PAN (5 letters, 4 digits, 1 letter),
     * registration number on that PAN, "Z", check character. e.g. 09AATCM5105A1ZL
     * Used by the company and ledger forms. A sale reaches another company by this number,
     * so a wrong one sends it nowhere (or to the wrong company).
     */
    public const GST_FORMAT = '/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/';

    public const GST_MESSAGE = 'Enter a valid 15-character GST No., e.g. 09AATCM5105A1ZL.';

    /**
     * The state each GST state code (first 2 digits of a GST No.) stands for, by its name in
     * the states table. Mostly the same number as states.id, except Dadra & Daman (25, 26),
     * Andhra Pradesh (28 old, 37 new) and Ladakh (38). The company form fills State from this.
     */
    public const GST_STATES = [
        '01' => 'Jammu And Kashmir', '02' => 'Himachal Pradesh', '03' => 'Punjab', '04' => 'Chandigarh',
        '05' => 'Uttarakhand', '06' => 'Haryana', '07' => 'Delhi', '08' => 'Rajasthan',
        '09' => 'Uttar Pradesh', '10' => 'Bihar', '11' => 'Sikkim', '12' => 'Arunachal Pradesh',
        '13' => 'Nagaland', '14' => 'Manipur', '15' => 'Mizoram', '16' => 'Tripura',
        '17' => 'Meghalaya', '18' => 'Assam', '19' => 'West Bengal', '20' => 'Jharkhand',
        '21' => 'Odisha', '22' => 'Chhattisgarh', '23' => 'Madhya Pradesh', '24' => 'Gujarat',
        '25' => 'The Dadra And Nagar Haveli And Daman And Diu', '26' => 'The Dadra And Nagar Haveli And Daman And Diu',
        '27' => 'Maharashtra', '28' => 'Andhra Pradesh', '29' => 'Karnataka', '30' => 'Goa',
        '31' => 'Lakshadweep', '32' => 'Kerala', '33' => 'Tamil Nadu', '34' => 'Puducherry',
        '35' => 'Andaman And Nicobar Islands', '36' => 'Telangana', '37' => 'Andhra Pradesh', '38' => 'Ladakh',
    ];

    // Udyam Registration No. of an MSME, e.g. UDYAM-UP-00-0000000
    public const MSME_FORMAT = '/^UDYAM-[A-Z]{2}-[0-9]{2}-[0-9]{7}$/';

    public const MSME_CATEGORIES = ['micro' => 'Micro', 'small' => 'Small', 'medium' => 'Medium'];

    /**
     * Whether the last character of a GST No. is the right check character for the first 14.
     * It catches most typing mistakes (a wrong or swapped character). Same sum as the form's script.
     */
    public static function gstCheckDigitOk($gst)
    {
        $chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $sum = 0;

        for ($i = 0; $i < 14; $i++) {
            $product = strpos($chars, $gst[$i]) * ($i % 2 ? 2 : 1);
            $sum += intdiv($product, 36) + $product % 36;
        }

        return $gst[14] === $chars[(36 - $sum % 36) % 36];
    }

    /**
     * The company form's input, tidied before it is checked: GST No., PAN and MSME No. in capitals
     * without spaces around them. A company that isn't GST (or MSME) registered keeps no number.
     */
    public static function tidyForm($request)
    {
        $clean = fn ($value) => strtoupper(trim((string) $value)) ?: null;
        $isGst = $request->boolean('is_gst');
        $isMsme = $request->boolean('is_msme');

        $request->merge([
            'pan_number'    => $clean($request->pan_number),
            'gst_number'    => $isGst ? $clean($request->gst_number) : null,
            'msme_no'       => $isMsme ? $clean($request->msme_no) : null,
            'msme_category' => $isMsme ? $request->msme_category : null,
        ]);
    }

    // The companies columns saved from the company form (after tidyForm and the formRules check)
    public static function formValues($request)
    {
        return [
            'company_name'     => $request->company_name,
            'company_email'    => $request->company_email,
            'company_phone_no' => $request->company_mobile,
            'pan'              => $request->pan_number,
            'is_gst'           => $request->boolean('is_gst'),
            'gst'              => $request->gst_number,
            'is_msme'          => $request->boolean('is_msme'),
            'msme_no'          => $request->msme_no,
            'msme_category'    => $request->msme_category,
        ];
    }

    /**
     * Rules of the company form (credential.company-form), for adding a company and for editing one.
     * $company: the company being edited, so its own name, email and GST No. don't count as taken.
     */
    public static function formRules($company = null)
    {
        $unique = fn ($column) => Rule::unique('companies', $column)->ignore($company?->id);

        return [
            'company_name'   => ['required', 'string', 'max:255', $unique('company_name')],
            'company_email'  => ['required', 'email', $unique('company_email')],
            'company_mobile' => 'required|string|max:20',
            'pan_number'     => ['required', 'string', 'max:20', function ($attribute, $value, $fail) {
                // A GST No. has the PAN inside it (characters 3 to 12), so the two must agree
                $gst = (string) request('gst_number');
                if (strlen($gst) == 15 && $value !== substr($gst, 2, 10)) {
                    $fail('PAN Number doesn\'t match the GST No. (it should be ' . substr($gst, 2, 10) . ').');
                }
            }],

            'is_gst'         => 'required|boolean',
            // Unique: sales from other companies reach this company by its GST No.
            'gst_number'     => ['nullable', 'required_if:is_gst,1', 'string', 'regex:' . self::GST_FORMAT, function ($attribute, $value, $fail) {
                if (preg_match(self::GST_FORMAT, $value) && !self::gstCheckDigitOk($value)) {
                    $fail('This GST No. isn\'t valid. Check it for a typing mistake.');
                }
            }, $unique('gst')],

            'is_msme'        => 'required|boolean',
            'msme_no'        => ['nullable', 'required_if:is_msme,1', 'regex:' . self::MSME_FORMAT],
            'msme_category'  => ['nullable', 'required_if:is_msme,1', Rule::in(array_keys(self::MSME_CATEGORIES))],

            'address'        => 'required|string',
            'branch_address' => 'nullable|string',
            'city'           => 'required|string|max:100',
            'state'          => 'required|string|max:100',
            'district'       => 'required|string|max:100',
            'pin_code'       => 'required|string|max:10',
        ];
    }

    public const FORM_MESSAGES = [
        'gst_number.regex'  => self::GST_MESSAGE,
        'gst_number.unique' => 'Another company already has this GST No.',
        'gst_number.required_if'    => 'Enter the GST No., or choose No for GST registered.',
        'msme_no.required_if'       => 'Enter the MSME No., or choose No for MSME registered.',
        'msme_no.regex'             => 'Enter the Udyam Registration No. like UDYAM-UP-00-0000000.',
        'msme_category.required_if' => 'Choose the MSME category.',
    ];

    // Logo upload of the company form: PNG / JPG / WEBP, up to 1 MB
    public const LOGO_RULES = 'nullable|image|mimes:png,jpg,jpeg,webp|max:1024';

    /**
     * The logo as a data: URI, put straight in the page's <img>, so it prints / saves to PDF
     * without a public link (the file is on the private local disk). Null when there is none.
     */
    public function logoDataUri()
    {
        if (!$this->logo_path || !Storage::disk('local')->exists($this->logo_path)) {
            return null;
        }

        $disk = Storage::disk('local');

        return 'data:' . $disk->mimeType($this->logo_path) . ';base64,' . base64_encode($disk->get($this->logo_path));
    }

    // The company's billing address (saved with the company form)
    public function billingAddress()
    {
        return $this->hasOne(Address::class)->where('type', 'Billing address');
    }

    // The users who work in this company (User Master), with their role and modules
    public function users()
    {
        return $this->belongsToMany(User::class)->withPivot('role', 'permissions')->withTimestamps();
    }
}
