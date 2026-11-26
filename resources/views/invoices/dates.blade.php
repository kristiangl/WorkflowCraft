<div class="form-grid">
    <label>Invoice date <input name="invoice_date" type="date" required value="{{ old('invoice_date', now('Australia/Perth')->toDateString()) }}"></label>
    <label>Due date <input name="due_date" type="date" required value="{{ old('due_date', now('Australia/Perth')->addDays(14)->toDateString()) }}"></label>
</div>
<label>Default GST <select name="gst_rate"><option value="0">No GST</option><option value="10" @selected(old('gst_rate') === '10')>GST 10%</option></select></label>
