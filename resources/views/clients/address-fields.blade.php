<label>Type <select name="type">
    <option value="postal" @selected($address?->type === 'postal')>Postal (used on invoices)</option>
    <option value="physical" @selected($address?->type === 'physical')>Physical</option>
</select></label>
<label>Street address <input name="line1" value="{{ $address?->line1 }}" maxlength="255" required></label>
<div class="form-grid">
    <label>Suburb or city <input name="city" value="{{ $address?->city }}" maxlength="255"></label>
    <label>State <input name="state" value="{{ $address?->state }}" maxlength="100"></label>
</div>
<div class="form-grid">
    <label>Postcode <input name="postcode" value="{{ $address?->postcode }}" maxlength="20"></label>
    <label>Country <input name="country" value="{{ $address?->country ?? 'Australia' }}" maxlength="100"></label>
</div>
