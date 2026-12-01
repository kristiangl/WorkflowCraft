@php($admin = auth()->user()->organisationRole() === 'admin')
@include('partials.tabs', ['label' => 'Settings sections', 'tabs' => array_values(array_filter([
    $admin ? ['settings.edit', 'General', 'settings.*'] : null,
    $admin ? ['setup.team', 'Organisation', 'setup.team'] : null,
    ['tasks.index', 'Task catalogue', 'tasks.*'],
    $admin ? ['templates.index', 'Document templates', 'templates.*'] : null,
    $admin ? ['setup.import-page', 'Import', ['setup.import-page', 'setup.time-import-page']] : null,
    $admin && \App\Models\Organisation::currentId() === \App\Models\Organisation::DEFAULT_ID ? ['updates.index', 'Updates', 'updates.*'] : null,
]))])
