<label>Client name <input name="name" value="{{ old('name', $client?->name) }}" maxlength="255" required></label>
<div class="form-grid">
    <label>Email <input name="email" type="email" value="{{ old('email', $client?->email) }}" maxlength="255"></label>
    <label>Phone <input name="phone" value="{{ old('phone', $client?->phone) }}" maxlength="100"></label>
</div>
<label>Website <input name="website" value="{{ old('website', $client?->website) }}" maxlength="255"></label>
<div class="form-grid">
    <label>ABN <input name="abn" value="{{ old('abn', $client?->abn) }}" inputmode="numeric" maxlength="20"></label>
    <label>ACN <input name="acn" value="{{ old('acn', $client?->acn) }}" inputmode="numeric" maxlength="20"></label>
</div>
