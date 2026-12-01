<div class="form-grid">
    <label>Invoice date <input name="invoice_date" type="date" data-invoice-date required value="{{ old('invoice_date', now(\App\Models\Organisation::timezone())->toDateString()) }}"></label>
    <label>Due date <input name="due_date" type="date" required value="{{ old('due_date', \App\Models\Organisation::dueDateFor(now(\App\Models\Organisation::timezone())->toDateString())) }}" data-due-date></label>
</div>
<label>Default GST <select name="gst_rate"><option value="0">No GST</option><option value="10" @selected(old('gst_rate') === '10')>GST 10%</option></select></label>
