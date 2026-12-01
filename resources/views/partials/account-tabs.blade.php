@include('partials.tabs', ['label' => 'Account sections', 'tabs' => [
    ['account.index', 'Profile', 'account.index'],
    ['account.security', 'Sign-in security', 'account.security'],
    ['organisations.index', 'Organisations', 'organisations.*'],
]])
