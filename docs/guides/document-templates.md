# Document templates and invoice layouts

Administrators control how exports look under **Settings → Document templates**. There are three layers:

1. **Branding for Word and PDF exports**: title, footer and accent colour for invoices, reports and payroll.
2. **An invoice layout designed in the app** (the layout builder).
3. **An uploaded Word invoice template** with merge fields.

Which of the last two (or the built-in layout) invoice PDFs use is chosen in **Settings → General → Invoice PDFs**.

## Branding exports

For each of Invoice, Report and Payroll you can set:

- **Title**: replaces the document title. Leave blank to use the default.
- **Footer**: up to 2,000 characters, printed under the table.
- **Accent colour**: a hex colour used for headings and table headers.

Title and footer accept these tags: `{title}`, `{organisation}` and `{reference}` (the invoice number, report slug or payroll file name).

The ABN, address and payment instructions that print on invoices come from **Settings → General**, not from this page.

## Designing an invoice layout

Open **Document templates → Invoice layout**.

### Blocks

Build the page from an ordered list of up to 60 blocks:

| Block | Use |
| --- | --- |
| Columns | Up to three side by side, each either the logo or text. Optional border. |
| Heading | Large text, optionally in the accent colour or boxed. |
| Text | Paragraphs with alignment, size, bold, bold-first-line and boxed options. |
| Details grid | `Label | value` rows in 1 to 3 columns. |
| Table | Rows from tasks, costs, time entries, every line or payments, with your own columns, widths and borders. |
| Totals | `Label | value` rows right-aligned at a chosen width. |
| Divider line, Space, Page break | Layout helpers. |

Any block can start a new page, or be hidden when the invoice has no rows of a chosen kind (tasks, costs, time entries, lines or payments).

### Merge fields in text

Write fields in braces: `{InvoiceNumber}`, `{ClientName}`, `{InvoiceDate:d/m/Y}` for a date in a chosen format. Names match Word templates. See [Template merge fields](../reference/template-fields.md). A line whose fields are all empty is dropped, so optional details never leave gaps. Money fields print as plain numbers, so write `${InvoiceTotal}` to show a dollar sign.

### Page settings

Margins (0 to 60 mm), font (Sans serif, Serif, Helvetica, Times, Monospace), size, text, accent and line colours, a logo (width 10 to 180 mm) and a footer with optional page numbers.

### Presets

Start from **Letterhead invoice** (follows the structure of a typical WorkflowMax Word invoice) or **Simple invoice**.

### Preview and save

The preview is a web page laid out as A4 sheets and updates as you type, so it works without a PDF viewer. Choose a real invoice to preview against. **Download PDF** produces the actual PDF from the unsaved layout. Save when you are happy, then set **Invoice PDFs** to the designed layout in Settings.

## Uploading a Word template

Upload a `.docx` (up to 10 MB) containing merge fields. WorkflowMax invoice templates work unchanged.

- Fields use the same names as WorkflowMax. See [Template merge fields](../reference/template-fields.md) for the full list.
- Repeating rows are marked `TableStart:Task` … `TableEnd:Task` (also `Time`, `Cost`, `Item` and `Payment`).
- Fields WorkflowCraft does not recognise are listed after upload and print empty.
- You can download or remove the template at any time. With none, invoices use the built-in layout.

**Word downloads** of an invoice always use the uploaded template. **PDFs** from it need LibreOffice (see below).

## PDFs from a Word template

Turning a Word template into a PDF needs LibreOffice's `soffice` program on the server.

- An administrator of the main organisation can enter its path under **Settings → General → Invoice PDFs**. The path is checked to be LibreOffice before it is saved.
- Alternatively set `WORKFLOWCRAFT_SOFFICE_BIN` in `.env`. It takes priority over the setting.
- Without it, PDFs fall back to the built-in layout and Word downloads still use your template.

## Choosing the invoice PDF layout

**Settings → General → Invoice PDFs** has three choices:

| Choice | Behaviour |
| --- | --- |
| Standard | The built-in layout. |
| Designed in the app | Your layout from the builder. |
| Uploaded Word template | The `.docx`, converted by LibreOffice. |
