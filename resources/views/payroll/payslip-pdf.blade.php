<!doctype html>
<html lang="en-AU">
<head>
<meta charset="utf-8">
<title>Payslip</title>
<style>
    body { font-family: DejaVu Sans, sans-serif; font-size: 10pt; color: #101c2d; }
    h2 { margin: 0; font-size: 15pt; } h3 { margin: 18px 0 6px; font-size: 11pt; }
    p { margin: 2px 0; }
    .payslip-head { display: table; width: 100%; border-bottom: 2px solid #101c2d; padding-bottom: 10px; margin-bottom: 10px; }
    .payslip-head > div { display: table-cell; vertical-align: top; } .payslip-title { text-align: right; font-size: 13pt; }
    table { width: 100%; border-collapse: collapse; }
    .payslip-facts th { text-align: left; color: #555; font-weight: normal; width: 18%; padding: 3px 0; } .payslip-facts td { padding: 3px 0; }
    .payslip-table th, .payslip-table td { border-bottom: 1px solid #ddd; padding: 4px 6px; text-align: left; }
    .payslip-table thead th { background: #f1f3f5; font-size: 9pt; }
    .num { text-align: right !important; }
    .payslip-net th, .payslip-net td { font-weight: bold; font-size: 11pt; border-top: 2px solid #101c2d; }
    .payslip-note { margin-top: 14px; color: #555; font-size: 8.5pt; }
</style>
</head>
<body>@include('payroll.partials.payslip')</body>
</html>
