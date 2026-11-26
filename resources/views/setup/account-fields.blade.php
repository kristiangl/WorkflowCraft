<div class="form-grid setup-account-fields">
    <label>Full name <input name="name" value="{{ old('name') }}" maxlength="255" autocomplete="name" required></label>
    <label>Work email <input name="email" type="email" value="{{ old('email') }}" maxlength="255" autocomplete="username" required></label>
    <label>Password <input name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" required><small>At least 12 characters.</small></label>
    <label>Confirm password <input name="password_confirmation" type="password" minlength="12" maxlength="72" autocomplete="new-password" required></label>
</div>
