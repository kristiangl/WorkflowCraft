<?php

return [
    // LibreOffice, used to turn uploaded Word templates into PDFs. Leave unset to look in the usual places;
    // without it, PDFs use the built-in layout and the Word download uses the uploaded template.
    'soffice' => env('WORKFLOWCRAFT_SOFFICE_BIN'),
];
