{{-- Scripts shared by the voucher forms (voucher.blade.php and entry-voucher.blade.php), inside their <script>:
     Document Proof list, no double save, and the draft kept in this tab. Needs a form #voucher-form,
     a file input #documents with a list #document-list, and $type / $entry. --}}
  @include('voucher.document-picker-script')

  // A double click on Submit must not save the voucher twice. A disabled button isn't sent,
  // so the one clicked (e.g. Save & Next) goes as a hidden field instead.
  document.getElementById("voucher-form").addEventListener("submit", function(e) {
    var form = e.target;

    if (e.submitter && e.submitter.name) {
      var clicked = document.createElement("input");
      clicked.type = "hidden";
      clicked.name = e.submitter.name;
      clicked.value = e.submitter.value;
      form.appendChild(clicked);
    }

    form.querySelectorAll('[type="submit"]').forEach(function(button) {
      button.disabled = true;
    });
  });

  // Draft: whatever is typed in the form is kept in this tab (sessionStorage),
  // so it is still there after the page is reloaded. Opening the page any other
  // way (Exit and come back, sidebar link, new tab) starts with an empty form.
  // Files can't be kept: the browser doesn't allow putting a file back into a file input.
  (function() {
    var form = document.getElementById("voucher-form");
    var key = "{{ $type }}-draft-{{ session('company_id') }}-{{ !empty($incoming) ? 'incoming-' . $incoming->id : ($entry->id ?? 'new') }}";

    // Fields that can't be kept in a draft (the automatic boxes have no name, so they are skipped anyway)
    var skip = ["_token", "_method", "documents[]", "remove_documents[]"];

    function fields() {
      return Array.prototype.filter.call(form.elements, function(el) {
        return el.name && skip.indexOf(el.name) === -1;
      });
    }

    function saveDraft() {
      var draft = {};
      fields().forEach(function(el) {
        draft[el.name] = el.value;
      });

      try {
        sessionStorage.setItem(key, JSON.stringify(draft));
      } catch (e) {
        // Storage blocked (e.g. private window): the form still works, just no draft
      }
    }

    function loadDraft() {
      var draft = null;

      try {
        draft = JSON.parse(sessionStorage.getItem(key));
      } catch (e) {
        return;
      }

      if (!draft) {
        return;
      }

      // Fill in page order, firing the same events as typing would, so the
      // balance boxes, Due Amount and Financial Year update too
      fields().forEach(function(el) {
        if (!(el.name in draft)) {
          return;
        }

        // Skip a ledger / option that no longer exists (e.g. ledger deleted)
        if (el.tagName === "SELECT" && !Array.prototype.some.call(el.options, function(option) { return option.value === draft[el.name]; })) {
          return;
        }

        el.value = draft[el.name];
        el.dispatchEvent(new Event("input"));
        el.dispatchEvent(new Event("change"));
      });
    }

    // Only a reload brings the draft back; any other visit throws it away
    var navigation = performance.getEntriesByType("navigation")[0];
    var isReload = navigation && navigation.type === "reload";

    if (!isReload) {
      try {
        sessionStorage.removeItem(key);
      } catch (e) {}
    }

    // When the form comes back from the server with an error, its own values win
    @if(!session()->hasOldInput())
      if (isReload) {
        loadDraft();
      }
    @endif

    form.addEventListener("input", saveDraft);
    form.addEventListener("change", saveDraft);
  })();
