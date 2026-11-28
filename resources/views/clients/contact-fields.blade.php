<div class="form-grid">
    <label>Name <input name="name" value="{{ $contact?->name }}" maxlength="255" required></label>
    <label>Position <input name="position" value="{{ $contact?->position }}" maxlength="255"></label>
</div>
<label>Email <input name="email" type="email" value="{{ $contact?->email }}" maxlength="255"></label>
<div class="form-grid">
    <label>Phone <input name="phone" value="{{ $contact?->phone }}" maxlength="100"></label>
    <label>Mobile <input name="mobile" value="{{ $contact?->mobile }}" maxlength="100"></label>
</div>
