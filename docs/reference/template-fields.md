# Template merge fields

These fields can be printed on invoices, in an uploaded Word template or in the in-app invoice layout. Names follow WorkflowMax, so existing WorkflowMax Word templates work unchanged. WorkflowCraft adds fields WorkflowMax could not print.

The same list is shown in the app under **Settings → Document templates**.

## How to write them

### In a Word template

Use Word mail-merge fields, written `«FieldName»`. Both simple and complex merge fields are supported.

| Switch | Effect |
| --- | --- |
| `\b "text"` | Text printed before the value, only when the value is not empty |
| `\f "text"` | Text printed after the value, only when the value is not empty |
| `\@ "d/m/Y"` | Date format for date fields |

Repeating rows: put `«TableStart:Name»` before the first field and `«TableEnd:Name»` after the last. Everything between repeats once per row. Inside a Word table the whole table row repeats, otherwise whole paragraphs repeat. Unknown fields print empty and are listed when you upload.

### In the invoice layout builder

Write fields in braces: `{InvoiceNumber}`, with a date format as `{InvoiceDate:d/m/Y}`. A line where every field is empty is left out. Money values are numbers without a dollar sign, so write `${InvoiceTotal}` when you want one. In a table block, column cells use the row fields of the table's source.

## Invoice

| Field | Value |
| --- | --- |
| `InvoiceNumber` | Invoice number |
| `InvoiceTitle` | "Tax invoice" when GST applies, otherwise "Invoice" |
| `InvoiceDate` | Invoice date |
| `InvoiceDueDate` | Due date |
| `InvoiceCutoffDate` | Billing cut-off date (the invoice date if none) |
| `InvoiceDescription` | Invoice description |
| `InvoiceStatus` | Draft, Approved, Paid or Void |
| `InvoiceSubTotal` | Total before GST |
| `InvoiceTaxTotal` | GST |
| `InvoiceTotal` | Total including GST |
| `InvoiceAmountPaid` | Payments received |
| `InvoiceAmountDue` | Balance due (zero for a void invoice) |
| `InvoiceTotalHours` | Hours billed |
| `PreferenceTaxName` | Tax name (GST) |
| `PaymentAdviceHeading` | Payment advice heading from Settings |
| `PaymentAdviceText` | Payment advice from Settings |
| `Today` | Today's date in the organisation's timezone |

## Client

| Field | Value |
| --- | --- |
| `ClientName` | Client name |
| `ClientABN` | Client ABN, formatted |
| `ClientACN` | Client ACN |
| `ClientEmail`, `ClientPhone`, `ClientWebsite` | Contact details |
| `ClientBillingAddress` | Postal address, or physical address if there is none |
| `ClientPostalAddress` | Postal address |
| `ClientPhysicalAddress` | Physical address |
| `ClientCustom <field name>` | A client custom field, for example `ClientCustom Professional Fee` |

`ClientCustom ABN`, `ACN`, `Email`, `Phone` and `Website` fall back to the matching built-in client field when no custom field of that name exists, so templates written around WorkflowMax's gaps keep working.

## Contact

The job's contact.

| Field | Value |
| --- | --- |
| `ContactName`, `ContactFirstName`, `ContactLastName` | Names |
| `ContactPosition`, `ContactSalutation`, `ContactAddressee` | Position, salutation and addressee |
| `ContactEmail`, `ContactPhone`, `ContactMobile` | Contact details |

## Job

| Field | Value |
| --- | --- |
| `JobNumber`, `JobName`, `JobDescription` | Job details |
| `OrderNumber` | Client order number |
| `JobCategory` | Category |
| `JobManager` | Job manager's name |
| `JobStartDate`, `JobDueDate` | Dates |
| `JobBudget` | Budget amount |
| `JobCustom <field name>` | A job custom field |

## Your organisation

| Field | Value |
| --- | --- |
| `OrganisationName` | Name as recorded on the invoice when it was created |
| `OrganisationABN` | ABN, formatted |
| `OrganisationAddress` | Address |

Older invoices without these recorded fall back to the organisation's current ABN and address.

## Repeating rows

Each region has its own row fields.

### `Task` (one row per task)

Time lines for the same job task and rate are combined into one row, as WorkflowMax does.

| Field | Value |
| --- | --- |
| `Description` | Task name and label |
| `Name` | Task name |
| `Label` | Task label |
| `Note` | Line note |
| `TimeDecimal` | Hours, for example 7.50 |
| `Time` | Hours and minutes, for example 7:30 |
| `Rate` | Hourly rate |
| `Amount` | Amount before GST |
| `AmountIncludingTax` | Amount including GST |
| `TaxRate` | GST rate |

### `Time` (each billed time entry)

| Field | Value |
| --- | --- |
| `Name` | Staff member |
| `Date` | Date worked |
| `Task` | Task |
| `Note` | Time entry note |
| `TimeDecimal`, `Time` | Hours as decimal, and as hours and minutes |
| `Rate` | Hourly rate |
| `Amount` | Amount before GST |

On an imported invoice, WorkflowMax does not say which time it billed. WorkflowCraft matches the imported billable time on the same job tasks, dated after the job's previous invoice up to this one.

### `Cost`

| Field | Value |
| --- | --- |
| `Description` | Cost description |
| `Note` | Note |
| `Quantity` | Quantity |
| `Rate` | Unit price |
| `Amount` | Amount before GST |
| `AmountIncludingTax` | Amount including GST |
| `TaxRate` | GST rate |

### `Item` (every line)

| Field | Value |
| --- | --- |
| `Description` | Line description |
| `Amount` | Amount before GST |
| `AmountIncludingTax` | Amount including GST |
| `TaxRate` | GST rate |

### `Payment`

| Field | Value |
| --- | --- |
| `Date` | Payment date |
| `Amount` | Amount |
| `Reference` | Reference |
