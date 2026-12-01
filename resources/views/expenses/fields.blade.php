<div class="form-grid">
    <label>Expense date <input type="date" name="expense_date" max="{{ now(\App\Models\Organisation::timezone())->toDateString() }}" required value="{{ $expense?->expense_date->toDateString() ?? old('expense_date', now(\App\Models\Organisation::timezone())->toDateString()) }}"></label>
    <label>Supplier <input name="supplier" maxlength="255" value="{{ $expense?->supplier ?? old('supplier') }}"></label>
    <label>Cost (AUD) <input name="cost_amount" type="number" min="0" max="9999999999.99" step="0.01" required value="{{ $expense?->cost_amount ?? old('cost_amount') }}"></label>
    <label>Charge-out (AUD) <input name="billable_amount" type="number" min="0" max="9999999999.99" step="0.01" value="{{ $expense?->billable_amount ?? old('billable_amount') }}" placeholder="Cost + {{ (float) \App\Models\Organisation::option('cost_markup') }}% markup"></label>
</div>
<label>Description <input name="description" maxlength="255" required value="{{ $expense?->description ?? old('description') }}"></label>
<input type="hidden" name="is_billable" value="0">
<label class="check"><input type="checkbox" name="is_billable" value="1" @checked($expense?->is_billable ?? old('is_billable', true))> Billable to client</label>
