{{-- The company form, shared by Register Your Company (after sign-up), Add New Company and Alter Company.
     $title: the heading, $companyName: the name to start with,
     $company: the company being edited (Alter Company only; then it saves with PUT) --}}
@php
  $company = $company ?? null;
  $address = $company?->billingAddress;
@endphp

<form action="{{ $company ? route('company.update', $company->id) : '/company/register' }}" method="POST" enctype="multipart/form-data" class="form-card auth-grid">
  @csrf
  @if($company)
    @method('PUT')
  @endif

  <div class="form-card-head col-full">
    {{ $title }}
    <span class="block text-xs font-normal text-muted-foreground">
      {{ $company ? 'Change the company details below and save.' : 'Create your company account by entering the details below.' }}
    </span>
  </div>

  {{-- Each field: name => [label, type, placeholder, required, value when editing] --}}
  @php
    $fields = [
        'company_name'   => ['Company Name', 'text', 'Enter your company name', true, $company?->company_name],
        'company_email'  => ['Company Email', 'email', 'Enter your company email', true, $company?->company_email],
        'company_mobile' => ['Company Mobile No.', 'tel', 'Enter your company mobile number', true, $company?->company_phone_no],
    ];
    // Yes / No questions: a new company starts as GST registered, not MSME
    $isGst = (string) old('is_gst', $company ? (int) $company->is_gst : 1);
    $isMsme = (string) old('is_msme', $company ? (int) $company->is_msme : 0);
    $placeFields = [
        'city'     => ['City', 'Enter city name'],
        'state'    => ['State', 'Enter state name'],
        'district' => ['District', 'Enter district name'],
        'pin_code' => ['Pin Code', 'Enter pin code'],
    ];
  @endphp

  @foreach ($fields as $name => [$label, $type, $placeholder, $required, $value])
    <div class="{{ $name == 'company_name' ? 'col-full' : '' }}">
      <label for="{{ $name }}" class="block text-sm font-medium text-foreground">
        {{ $label }} @if($required)<span class="text-destructive-text">*</span>@endif
      </label>
      <input type="{{ $type }}" id="{{ $name }}" name="{{ $name }}"
        value="{{ old($name, $company ? $value : ($name == 'company_name' ? $companyName : '')) }}"
        @if($required) required @endif @if($name == 'company_name') autofocus @endif
        placeholder="{{ $placeholder }}" class="field-input mt-1.5">
      @error($name)
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>
  @endforeach

  <!-- GST: Yes shows the GST No., which fills PAN and State -->
  <div>
    <span class="block text-sm font-medium text-foreground">GST Registered? <span class="text-destructive-text">*</span></span>
    <div class="yes-no mt-1.5">
      <label><input type="radio" name="is_gst" value="1" @checked($isGst === '1') class="accent-primary"> Yes</label>
      <label><input type="radio" name="is_gst" value="0" @checked($isGst !== '1') class="accent-primary"> No</label>
    </div>
  </div>

  <div id="gst-box" @if($isGst !== '1') hidden @endif>
    <label for="gst_number" class="block text-sm font-medium text-foreground">GST Number <span class="text-destructive-text">*</span></label>
    <input type="text" id="gst_number" name="gst_number" value="{{ old('gst_number', $company?->gst) }}" maxlength="15"
      placeholder="e.g. 09AATCM5105A1ZL" autocomplete="off" class="field-input mt-1.5 uppercase">
    @error('gst_number')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
    {{-- Filled by the script below as the GST No. is typed --}}
    <p id="gst-note" class="mt-1 text-xs text-muted-foreground">
      {{ $company ? 'Companies that sell to you on this software find you by this GST No.' : 'PAN Number and State fill in from the GST No.' }}
    </p>
  </div>

  <div>
    <label for="pan_number" class="block text-sm font-medium text-foreground">PAN Number <span class="text-destructive-text">*</span></label>
    <input type="text" id="pan_number" name="pan_number" value="{{ old('pan_number', $company?->pan) }}" required maxlength="10"
      placeholder="Enter PAN Number" class="field-input mt-1.5 uppercase">
    @error('pan_number')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </div>

  <!-- MSME: Yes shows the Udyam No. and the category -->
  <div>
    <span class="block text-sm font-medium text-foreground">MSME Registered? <span class="text-destructive-text">*</span></span>
    <div class="yes-no mt-1.5">
      <label><input type="radio" name="is_msme" value="1" @checked($isMsme === '1') class="accent-primary"> Yes</label>
      <label><input type="radio" name="is_msme" value="0" @checked($isMsme !== '1') class="accent-primary"> No</label>
    </div>
  </div>

  <div class="msme-box" @if($isMsme !== '1') hidden @endif>
    <label for="msme_no" class="block text-sm font-medium text-foreground">MSME No. (Udyam) <span class="text-destructive-text">*</span></label>
    <input type="text" id="msme_no" name="msme_no" value="{{ old('msme_no', $company?->msme_no) }}" maxlength="19"
      placeholder="e.g. UDYAM-UP-00-0000000" autocomplete="off" class="field-input mt-1.5 uppercase">
    @error('msme_no')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </div>

  <div class="msme-box" @if($isMsme !== '1') hidden @endif>
    <label for="msme_category" class="block text-sm font-medium text-foreground">MSME Category <span class="text-destructive-text">*</span></label>
    <select id="msme_category" name="msme_category" class="field-input mt-1.5">
      <option value="">Select category</option>
      @foreach (\App\Models\Company::MSME_CATEGORIES as $value => $label)
        <option value="{{ $value }}" @selected(old('msme_category', $company?->msme_category) == $value)>{{ $label }}</option>
      @endforeach
    </select>
    @error('msme_category')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </div>

  <!-- Logo (Alter Company): printed on the company's Quotation, Orders, Vouchers and their PDFs -->
  @if($company)
    @php $logo = $company->logoDataUri(); @endphp
    <div class="col-full">
      <label for="logo" class="block text-sm font-medium text-foreground">Company Logo</label>
      <div class="mt-1.5 flex flex-wrap items-center gap-4">
        <div class="flex items-center justify-center rounded-lg border border-input bg-background p-2" style="width: 9rem; height: 5rem">
          <img id="logo-preview" src="{{ $logo }}" alt="Company logo" style="max-width: 100%; max-height: 100%; object-fit: contain; {{ $logo ? '' : 'display: none' }}">
          <span id="logo-empty" class="text-xs text-muted-foreground" @if($logo) hidden @endif>No logo</span>
        </div>
        <div class="flex-1" style="min-width: 14rem">
          <input type="file" id="logo" name="logo" accept="image/png,image/jpeg,image/webp" class="field-input py-1.5">
          <p class="mt-1 text-xs text-muted-foreground">PNG, JPG or WEBP, up to 1 MB. Shown on printed / PDF documents.</p>
          @if($logo)
            <label class="mt-1.5 flex items-center gap-2 text-sm text-foreground">
              <input type="checkbox" name="remove_logo" value="1" id="remove_logo" class="accent-primary"> Remove logo
            </label>
          @endif
          @error('logo')
            <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
          @enderror
        </div>
      </div>
    </div>
  @endif

  <!-- Address section -->
  <div class="auth-section col-full">Address</div>

  <div class="col-full">
    <label for="address" class="block text-sm font-medium text-foreground">Company Address <span class="text-destructive-text">*</span></label>
    <textarea id="address" name="address" rows="3" required placeholder="Enter complete company address"
      class="field-input mt-1.5 py-2">{{ old('address', $address?->address) }}</textarea>
    @error('address')
      <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
    @enderror
  </div>

  @foreach ($placeFields as $name => [$label, $placeholder])
    <div>
      <label for="{{ $name }}" class="block text-sm font-medium text-foreground">{{ $label }} <span class="text-destructive-text">*</span></label>
      <input type="text" id="{{ $name }}" name="{{ $name }}" value="{{ old($name, $address?->$name) }}" required
        placeholder="{{ $placeholder }}" class="field-input mt-1.5">
      @error($name)
        <p class="mt-1 text-sm text-destructive-text">{{ $message }}</p>
      @enderror
    </div>
  @endforeach

  <div class="form-card-foot col-full">
    <button type="submit" class="auth-button">{!! $company ? 'Save Changes' : 'Register &amp; Proceed' !!}</button>
    @if($company)
      <a href="{{ route('company-setting') }}" class="auth-button-light text-center">Back</a>
    @else
      <button type="button" onclick="history.back()" class="auth-button-light">Back</button>
    @endif
  </div>
</form>

<script>
  (function () {
    var form = document.currentScript.previousElementSibling;
    var gstBox = document.getElementById('gst-box');
    var gstInput = document.getElementById('gst_number');
    var gstNote = document.getElementById('gst-note');
    var noteText = gstNote.textContent.trim();
    var panInput = document.getElementById('pan_number');
    var stateInput = document.getElementById('state');
    var msmeBoxes = form.querySelectorAll('.msme-box');

    // GST state code (first 2 digits) -> state name, from Company::GST_STATES
    var gstStates = @json(\App\Models\Company::GST_STATES);
    var gstFormat = /^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z][1-9A-Z]Z[0-9A-Z]$/;
    var chars = '0123456789ABCDEFGHIJKLMNOPQRSTUVWXYZ';

    // The last character of a GST No. is a check character worked out from the first 14
    // (same sum as Company::gstCheckDigitOk), so most typing mistakes show up at once
    function checkDigitOk(gst) {
      var sum = 0;
      for (var i = 0; i < 14; i++) {
        var product = chars.indexOf(gst[i]) * (i % 2 ? 2 : 1);
        sum += Math.floor(product / 36) + product % 36;
      }
      return gst[14] === chars[(36 - sum % 36) % 36];
    }

    function showNote(text, isError) {
      gstNote.textContent = text;
      gstNote.className = 'mt-1 text-xs ' + (isError ? 'text-destructive-text' : 'text-muted-foreground');
    }

    // A full, valid GST No. fills PAN and State; a wrong one says so
    function readGst() {
      var gst = gstInput.value.trim().toUpperCase();

      if (gst.length < 15) {
        showNote(noteText, false);
        return;
      }
      if (!gstFormat.test(gst) || !checkDigitOk(gst)) {
        showNote('This GST No. isn\'t valid. Check it for a typing mistake.', true);
        return;
      }

      panInput.value = gst.substring(2, 12);
      var state = gstStates[gst.substring(0, 2)];
      if (state) {
        stateInput.value = state;
      }
      showNote('PAN ' + gst.substring(2, 12) + (state ? ' and State ' + state : '') + ' filled from the GST No.', false);
    }

    // Yes shows the number box(es) and makes them required; No hides them
    function toggle(name, boxes, required) {
      var yes = form.querySelector('input[name="' + name + '"]:checked').value === '1';
      boxes.forEach(function (box) { box.hidden = !yes; });
      required.forEach(function (input) { input.required = yes; });
    }

    function toggleGst() { toggle('is_gst', [gstBox], [gstInput]); }
    function toggleMsme() {
      toggle('is_msme', msmeBoxes, [document.getElementById('msme_no'), document.getElementById('msme_category')]);
    }

    form.querySelectorAll('input[name="is_gst"]').forEach(function (r) { r.addEventListener('change', toggleGst); });
    form.querySelectorAll('input[name="is_msme"]').forEach(function (r) { r.addEventListener('change', toggleMsme); });
    gstInput.addEventListener('input', readGst);

    toggleGst();
    toggleMsme();

    // Logo: show the picked image before saving
    var logoInput = document.getElementById('logo');
    if (logoInput) {
      logoInput.addEventListener('change', function () {
        var file = logoInput.files[0];
        if (!file) return;
        var preview = document.getElementById('logo-preview');
        preview.src = URL.createObjectURL(file);
        preview.style.display = '';
        document.getElementById('logo-empty').hidden = true;
        var remove = document.getElementById('remove_logo');
        if (remove) remove.checked = false;
      });
    }
  })();
</script>
