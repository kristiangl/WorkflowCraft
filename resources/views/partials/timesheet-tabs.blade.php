@include('partials.tabs', ['label' => 'Timesheet sections', 'tabs' => array_values(array_filter([
    ['timesheets.index', 'My timesheet', 'timesheets.index'],
    ['leave.index', 'Leave', 'leave.*'],
    auth()->user()->canManageJobs() ? ['timesheets.queue', 'Review queue', ['timesheets.queue', 'timesheets.review']] : null,
]))])
