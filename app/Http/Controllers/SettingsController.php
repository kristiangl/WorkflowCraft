<?php

namespace App\Http\Controllers;

use App\Models\Invoice;
use App\Models\Organisation;
use App\Models\WorkJob;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SettingsController extends Controller
{
    public function edit(Request $request)
    {
        $this->authorizeAdmin($request);
        $organisation = Organisation::current();

        $converter = app(\App\Services\Templates\WordToPdf::class);

        return view('settings.index', [
            'organisation' => $organisation,
            'installationAdmin' => Organisation::currentId() === Organisation::DEFAULT_ID,
            'converter' => $converter->binary(),
            'hasWord' => (bool) \App\Models\DocumentTemplate::where('kind', 'invoice')->value('docx_path'),
            'hasDesign' => (bool) \App\Models\DocumentTemplate::where('kind', 'invoice')->value('layout'),
            'settings' => array_replace(Organisation::SETTINGS, $organisation->settings ?? [], [
                'invoice_next' => $organisation->setting('invoice_next') ?? ((int) Invoice::max('number') + 1),
                'job_next' => $organisation->setting('job_next') ?? $this->suggestedJobNumber(),
            ]),
        ]);
    }

    public function update(Request $request)
    {
        $this->authorizeAdmin($request);
        $organisation = Organisation::current();
        $request->merge(['abn' => preg_replace('/\s+/', '', (string) $request->input('abn')) ?: null]);
        $data = $request->validate([
            'abn' => ['nullable', 'digits:11', fn ($attribute, $value, $fail) => OrganisationController::validAbn($value) ? null : $fail('Enter a valid 11-digit ABN.')],
            'address' => 'nullable|string|max:500',
            'timezone' => ['required', Rule::in(timezone_identifiers_list())],
            'payment_instructions' => 'nullable|string|max:1000',
            'invoice_prefix' => 'nullable|string|max:20',
            'invoice_pad' => 'required|integer|between:0,10',
            'invoice_next' => 'required|integer|between:1,999999999',
            'job_auto' => 'required|boolean',
            'job_prefix' => 'nullable|string|max:20',
            'job_pad' => 'required|integer|between:0,10',
            'job_next' => 'required|integer|between:1,999999999',
            'payment_term_days' => 'required|integer|between:0,365',
            'payment_term_rule' => 'required|in:after_invoice,following_month,current_month,after_month_end',
            'payment_advice_heading' => 'nullable|string|max:120',
            'timesheet_notes' => 'required|in:none,task,detail',
            'invoiced_job_state' => 'nullable|in:active,on_hold,completed,cancelled',
            'cost_markup' => 'required|numeric|between:0,1000',
            'time_rounding' => 'required|in:0,5,6,10,15,20,30',
            'time_format' => 'required|in:decimal,clock',
            'future_time' => 'sometimes|boolean',
            'self_review' => 'sometimes|boolean',
            'full_time_hours_per_day' => 'sometimes|numeric|decimal:0,2|between:1,24',
            'super_rate' => 'sometimes|numeric|decimal:0,2|between:0,100',
            'timesheet_period' => 'sometimes|in:weekly,fortnightly',
            'timesheet_anchor' => 'nullable|required_if:timesheet_period,fortnightly|date_format:Y-m-d',
            'wip_lock_date' => 'nullable|date_format:Y-m-d',
            'period_lock_date' => 'nullable|date_format:Y-m-d',
            'require_two_factor' => 'required|boolean',
            'invoice_pdf_layout' => 'sometimes|in:built_in,designed,word',
            'soffice_path' => 'nullable|string|max:500',
            'remember_days' => 'sometimes|integer|between:0,365',
            'wallboard_enabled' => 'sometimes|boolean',
            'wallboard_password' => 'nullable|string|min:8|max:255',
            'wallboard_refresh' => 'sometimes|integer|in:1,2,5,10,15,30',
        ]);
        // The LibreOffice path is for the whole installation and runs a program, so only the main organisation's
        // admins set it, and only to a program that identifies itself as LibreOffice.
        unset($data['soffice_path'], $data['remember_days']);
        if (! empty($data['timesheet_anchor']) && ! \Carbon\CarbonImmutable::parse($data['timesheet_anchor'])->isMonday()) {
            throw \Illuminate\Validation\ValidationException::withMessages(['timesheet_anchor' => 'Choose a Monday for the first day of a fortnight.']);
        }
        $wallboardPassword = $data['wallboard_password'] ?? null;
        unset($data['wallboard_password']);
        if (($data['wallboard_enabled'] ?? false) && ! $wallboardPassword && ! $organisation->setting('wallboard_password')) {
            throw \Illuminate\Validation\ValidationException::withMessages(['wallboard_password' => 'Set a wallboard password to turn on the office wallboard.']);
        }
        if (Organisation::currentId() === Organisation::DEFAULT_ID && $request->has('remember_days')) {
            $installation = Organisation::installation();
            $installation->settings = array_replace($installation->settings ?? [], ['remember_days' => (int) $request->input('remember_days')]);
            $installation->save();
            $organisation->refresh();
        }
        if (Organisation::currentId() === Organisation::DEFAULT_ID && $request->has('soffice_path')) {
            $path = trim((string) $request->input('soffice_path'));
            if ($path !== '' && ($problem = app(\App\Services\Templates\WordToPdf::class)->check($path))) {
                throw \Illuminate\Validation\ValidationException::withMessages(['soffice_path' => $problem]);
            }
            $installation = Organisation::installation();
            $installation->settings = array_replace($installation->settings ?? [], ['soffice_path' => $path !== '' ? $path : null]);
            $installation->save();
            if ($organisation->is($installation)) {
                $organisation->refresh();
            }
        }

        $settings = [];
        foreach (array_diff(array_keys(Organisation::SETTINGS), ['soffice_path', 'remember_days', 'wallboard_password']) as $key) {
            if (array_key_exists($key, $data)) {
                $settings[$key] = $data[$key];
            }
        }
        foreach (['invoice_pad', 'invoice_next', 'job_pad', 'job_next', 'payment_term_days', 'time_rounding'] as $key) {
            $settings[$key] = (int) $settings[$key];
        }
        $settings['job_auto'] = (bool) $settings['job_auto'];
        $settings['require_two_factor'] = (bool) $settings['require_two_factor'];
        foreach (['future_time', 'self_review'] as $key) {
            if (array_key_exists($key, $settings)) {
                $settings[$key] = (bool) $settings[$key];
            }
        }
        foreach (['full_time_hours_per_day', 'super_rate'] as $key) {
            if (array_key_exists($key, $settings)) {
                $settings[$key] = (float) $settings[$key];
            }
        }
        if (array_key_exists('wallboard_enabled', $settings)) {
            $settings['wallboard_enabled'] = (bool) $settings['wallboard_enabled'];
        }
        if (array_key_exists('wallboard_refresh', $settings)) {
            $settings['wallboard_refresh'] = (int) $settings['wallboard_refresh'];
        }
        if ($wallboardPassword) {
            $settings['wallboard_password'] = \Illuminate\Support\Facades\Hash::make($wallboardPassword);
        }
        $settings['cost_markup'] = (float) $settings['cost_markup'];
        $settings['invoice_prefix'] ??= '';
        $settings['job_prefix'] ??= '';
        $settings['invoiced_job_state'] ??= '';

        $organisation->update([
            'abn' => $data['abn'], 'address' => $data['address'] ?? null, 'timezone' => $data['timezone'],
            'payment_instructions' => $data['payment_instructions'] ?? null,
            'settings' => array_replace($organisation->settings ?? [], $settings),
        ]);

        return redirect()->route('settings.edit')->with('notice', 'Settings saved.');
    }

    /** The next invoice number the sequence will issue, skipping numbers already used. */
    public static function nextInvoiceNumber(Organisation $organisation): string
    {
        $next = $organisation->setting('invoice_next') ?? ((int) Invoice::max('number') + 1);

        return self::format($organisation->setting('invoice_prefix'), $organisation->setting('invoice_pad'), $next);
    }

    /**
     * Format a sequence number. The prefix may use {FY} for the Australian financial year (2627 for July 2026
     * to June 2027), {YYYY} and {YY}, taken from $date (today when not given).
     */
    public static function format(?string $prefix, int $pad, int $number, \DateTimeInterface|string|null $date = null): string
    {
        $date = \Carbon\CarbonImmutable::parse($date ?? Organisation::today());
        $start = $date->month >= 7 ? $date->year : $date->year - 1;
        $prefix = strtr($prefix ?? '', [
            '{FY}' => substr((string) $start, -2).substr((string) ($start + 1), -2),
            '{YYYY}' => $date->format('Y'), '{YY}' => $date->format('y'),
        ]);

        return $prefix.str_pad((string) $number, $pad, '0', STR_PAD_LEFT);
    }

    /** One more than the highest plain job number, to start an automatic sequence from. */
    private function suggestedJobNumber(): int
    {
        return (int) WorkJob::pluck('job_number')->map(fn ($number) => (int) preg_replace('/\D+/', '', (string) $number))->max() + 1;
    }

    private function authorizeAdmin(Request $request): void
    {
        abort_unless($request->user()->organisationRole() === 'admin', 403);
    }
}
