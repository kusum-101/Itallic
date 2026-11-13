{{-- Script for voucher/item-table, used inside the <script> of the Sales / Purchase and Quotation forms.
     itemRows(onChange) sets up the rows and calls onChange(itemsTotal, lines) whenever they change,
     lines = [{ value, gst }, ...] (each row's value before tax and its GST %), for the form's Summary.
     It returns { refresh }: call it once the Summary is ready, and when something else changes it. --}}
  // 1234.5 -> "1,234.50"
  function svMoney(n) {
    return n.toLocaleString("en-IN", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  // A field's number, 0 when empty
  function svNum(el) {
    return parseFloat(el.value) || 0;
  }

  function itemRows(onChange) {
    // Sample goods / services until Inventory is made: picking one fills HSN, Rate and GST
    var items = [
      { name: "Cotton Shirt", hsn: "6205", rate: 450, gst: 5 },
      { name: "Steel Water Bottle 1L", hsn: "7323", rate: 299, gst: 18 },
      { name: "Office Chair", hsn: "9401", rate: 3500, gst: 18 },
      { name: "A4 Paper Ream", hsn: "4802", rate: 280, gst: 12 },
      { name: "Installation Service", hsn: "9987", rate: 500, gst: 18 }
    ];

    var rows = document.getElementById("item-rows");
    var rowTemplate = document.getElementById("item-row");
    var rateMode = document.getElementById("rate-mode");

    function field(row, name) {
      return row.querySelector('[data-field="' + name + '"]');
    }

    function addRow() {
      var row = rowTemplate.content.firstElementChild.cloneNode(true);
      var select = field(row, "item");

      items.forEach(function(item, index) {
        select.add(new Option(item.name, index));
      });

      select.addEventListener("change", function() {
        var item = items[select.value];
        if (!item) return;
        field(row, "hsn").value = item.hsn;
        field(row, "rate").value = item.rate;
        field(row, "gst").value = item.gst;
        if (!field(row, "qty").value) field(row, "qty").value = 1;
        calculate();
      });

      row.querySelector("[data-remove-row]").addEventListener("click", function() {
        row.remove();
        if (!rows.children.length) addRow();
        number();
        calculate();
      });

      rows.appendChild(row);
      number();
      return row;
    }

    function number() {
      Array.prototype.forEach.call(rows.children, function(row, index) {
        row.querySelector("[data-sr]").textContent = index + 1;
      });
    }

    // Each row: Qty x Rate - Disc. Inclusive GST: the GST is taken out of the rate.
    // Amount is the row's value before tax; the tax is added in the Summary.
    function calculate() {
      var totals = { qty: 0, disc: 0, amount: 0 };
      var lines = [];
      var inclusive = rateMode.value === "inclusive";

      Array.prototype.forEach.call(rows.children, function(row) {
        var gross = svNum(field(row, "qty")) * svNum(field(row, "rate"));
        var disc = field(row, "disc_type").value === "%" ? gross * svNum(field(row, "disc")) / 100 : svNum(field(row, "disc"));
        disc = Math.min(disc, gross);
        var gst = svNum(field(row, "gst"));
        var value = inclusive ? (gross - disc) / (1 + gst / 100) : gross - disc;

        field(row, "amount").value = gross ? svMoney(value) : "";
        totals.qty += svNum(field(row, "qty"));
        totals.disc += disc;
        totals.amount += value;
        lines.push({ value: value, gst: gst });
      });

      document.querySelector('[data-total="qty"]').textContent = svMoney(totals.qty);
      document.querySelector('[data-total="disc"]').textContent = svMoney(totals.disc);
      document.querySelector('[data-total="amount"]').textContent = svMoney(totals.amount);

      onChange(totals.amount, lines);
    }

    document.getElementById("add-row").addEventListener("click", function() {
      field(addRow(), "item").focus();
    });

    rows.addEventListener("input", calculate);
    rows.addEventListener("change", calculate);
    rateMode.addEventListener("change", calculate);

    addRow();

    return { refresh: calculate };
  }
