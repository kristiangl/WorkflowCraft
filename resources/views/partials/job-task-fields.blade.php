@php($retain = (string) old('form_assignment') === (string) ($assignment?->id ?? 'new'))
<div class="form-grid">
    <label>Label <input name="label" maxlength="255" placeholder="Optional, e.g. Stage 2" value="{{ $retain ? old('label') : $assignment?->label }}"></label>
    <label>Estimated hours <input name="estimated_hours" type="number" min="0" max="99999999.99" step="0.01" value="{{ $retain ? old('estimated_hours') : $assignment?->estimated_hours }}"></label>
    <label>Rate override (AUD/hr) <input name="override_billable_rate" type="number" min="0" max="99999999.99" step="0.01" placeholder="Use catalogue rate" value="{{ $retain ? old('override_billable_rate') : $assignment?->override_billable_rate }}"></label>
</div>
