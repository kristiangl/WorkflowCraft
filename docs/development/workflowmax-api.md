# WorkflowMax API v2 reference (for the API import)

Field lists extracted from the published WorkflowMax API v2 reference at https://api-docs.workflowmax.com/ (December 2026), kept here so the importer's mapping can be checked without re-reading the docs site, which hides nested fields in its rendered view.

## Authentication

- OAuth 2.0 Authorization Code grant. Register an app in the WorkflowMax Developer Portal to get a Client ID and Client Secret. The connecting user needs the "Authorize 3rd Party Full Access" privilege.
- Authorise: `GET https://oauth.workflowmax.com/oauth/authorize` with `response_type=code`, `client_id`, `redirect_uri` (HTTPS, exact match), `scope=openid email profile workflowmax offline_access`, `state`, `prompt=consent`.
- Token: `POST https://oauth.workflowmax.com/oauth/token`, form body (`application/x-www-form-urlencoded`): `grant_type=authorization_code`, `code`, `redirect_uri`, `client_id`, `client_secret`.
- Refresh: same URL, `grant_type=refresh_token`, `refresh_token`, `client_id`, `client_secret`, `scope`.
- Access tokens last 30 minutes, refresh tokens 60 days. The access token is a JWT whose payload holds the organisation ID used in the `account-id` header.
- Every call: `Authorization: Bearer {token}` and `account-id: {organisation ID}`. Base URL `https://api.workflowmax.com/v2`. JSON. Rate limit 60 requests per minute per Client ID and account; 429 responses carry `Retry-After`.
- Lists take `page` and a page size (`pageSize` on most endpoints, `pagesize` on invoices, jobs and costs; up to 1000) and return `{ "data": [...], "total": n }`.

## Resync rules (importer)

`WorkflowMaxImport` treats a record from an earlier API import as still owned by WorkflowMax when its `updated_at` is on or before `workflowmax_connections.last_synced_at` (set by `WorkflowMaxApiImportController::import` after each import; before the first one, `organisations.workflowmax_imported_at` stands in). Those records follow WorkflowMax: jobs via `save(..., overwrite: true)` (never clearing `KEEP_WHEN_MISSING`), invoices via `syncInvoice()` (drafts rebuilt only when lines differ; issued invoices gain missing payments by date and amount and move approved → paid/void only), and time entries matched by their own WorkflowMax ID get hours, notes and billability when not invoiced, locked or on a submitted post-switch-over timesheet. Everything else keeps the fill-empty-fields rule. Export (ZIP) imports never resync. The **Resync from WorkflowMax** button in `public/workflowmax-import.js` runs download (restart) → preview → import, stopping at the preview if any staff need a choice.

## Endpoint fields

```

########   get /v2/timesheets
  [query] job = 00000000-0000-4000-8000-000000000123
  [query] jobtask = 00000000-0000-4000-8000-000000000123
  [query] staff = 00000000-0000-4000-8000-000000000123
  [query] updatedSince = 2025-07-11
  [query] includes = custom-fields
  [query] createdFrom = 2025-07-11
  [query] createdTo = 2025-07-11
  [query] dateFrom = 2025-07-11
  [query] dateTo = 2025-07-11
  [query] page = 20
  [query] pageSize = 20
  [query] sort = updated
  [query] order = asc
  [query] invoice = <blank>
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data The array containing the timesheet data.
      - 0 
        - uuid The unique identifier of the timesheet entry.
        - job 
          - uuid The unique identifier of the job associated with the timesheet entry.
          - jobNumber The job number of the job associated with the timesheet entry.
          - name The job name of the job associated with the timesheet entry.
        - jobTask 
          - uuid The unique identifier of the job task associated with the timesheet entry.
          - name The name of the job task associated with the timesheet entry.
          - label The label of the job task associated with the timesheet entry.
        - staff 
          - uuid The unique identifier of the staff associated with the timesheet entry.
          - firstName The first name of the staff associated with the timesheet entry.
          - lastName The last name of the staff associated with the timesheet entry.
        - time The time in minutes of the timesheet entry.
        - startTime The start time of the timesheet entry. Only populate when have value.
        - endTime The end time of the timesheet entry. Only populate when have value.
        - date The date of the timesheet entry.
        - note Additional notes or comments related to the timesheet entry.
        - billable Indicates if the timesheet entry is billable.
        - submittedAt The UTC date and time when the timesheet entry was submitted.
        - customFields Returns when includes=custom-fields.
          - 0 Placeholder parameter description.
            - uuid The unique identifier for the timesheet entry's custom field.
            - name The name for the timesheet entry's custom field.
            - value The value for the timesheet entry's custom field.
        - wip Returns when includes=wip. This option is only available to feature flagged client.
          - baseRate The base rate of the timesheet.
          - costAmount The total cost amount of the timesheet.
          - standardRate The standard rate of the timesheet.
          - standardAmount The total standard amount of the timesheet.
          - chargeRate The charge rate of the timesheet.
          - chargeAmount The total charge amount of the timesheet.
          - invoice Returns invoice information when the timesheet was invoiced.
            - invoiceUUID The unique identifier of the invoice.
            - invoiceTaskUUID The unique identifier of the invoice task associated with the timesheet.
            - invoiceDate The date of the invoice.
            - invoiceRate The invoice rate of the timesheet.
            - invoiceTime The invoiced time in minutes of the timesheet.
            - invoiceAmount The total invoiced amount of the timesheet.
            - writeonAmount The writeon amount of the timesheet. Negative amount refers to write off and positive amount refers 
        - createdAt The UTC date and time when the timesheet was created.
        - updatedAt The UTC date and time when the timesheet was last updated.
    - total The total number of timesheets returned in the response.

########   get /v2/accounts
  [query] updatedSince = 2025-08-01
  [query] page = 1
  [query] pageSize = 100
  [query] sort = None
  [query] order = None
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data 
      - 0 
        - uuid The unique identifier of the account code.
        - code The code of the account.
        - type The type of the account, i.e. Income or Expense
        - name The name of the account.
        - createdAt The UTC date and time when the account was created.
        - updatedAt The UTC date and time when the account was last updated.
        - deletedAt The UTC date and time when the account was deleted.
    - total The total number of accounts returned.

########   GET /v2/me
  RESPONSE 200 The request was successful and the response contains the requested data.
    - User 
      - UUID The unique identifier of the organization user.
      - Name The name of the organization user.
      - Email The email of the organization user.
    - Organization 
      - Name The name of the organization.

########   get /v2/invoices
  [query] client = 00000000-0000-4000-8000-000000000123
  [query] updatedSince = 2025-07-11
  [query] status = draft
  [query] includes = jobs,details,notes,payments (default: null).
  [query] createdFrom = 2025-07-11
  [query] createdTo = 2025-07-11
  [query] page = 56
  [query] pagesize = 5
  [query] sort = updated
  [query] order = desc
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data 
      - 0 
        - uuid The unique identifier for the invoice.
        - invoiceNumber The unique invoice number for the invoice. It is only populated when the invoice is not a draft.
        - description The description or details related to the invoice.
        - clientUUID The unique identifier for the client associated with the invoice.
        - contactUUID The unique identifier for the contact associated with the invoice.
        - date The date of the invoice.
        - dueDate The due date for the invoice payment.
        - sent Indicates whether the invoice has been sent to client.
        - status The status of the invoice, e.g. draft, cancelled, approved.
        - type The type of the invoice, e.g. progress invoice or final invoice.
        - mode The mode of the invoice, e.g. actual or quoted.
        - progressDate The progress date of the invoice, only the WIP on or before the progress date will be retrieved when
        - fixedPrice Indicate whether the price of the invoice is based on a fixed price. It is in calculated price if va
        - amountExTax The total amount of the invoice excluding taxes.
        - amountIncTax The total amount of the invoice including taxes.
        - amountPaid The total amount paid for the invoice.
        - datePaid The date when the invoice was paid.
        - jobs Returns when includes=jobs. It returns the list of jobs included in the invoice.
          - 0 
            - uuid The unique identifier for the job.
            - number The unique number assigned to the job.
            - name The name of the job.
            - description A brief description of the job.
            - clientOrderNumber The client's order number of the job.
            - taskInvoiceMode The mode of invoicing for the job, e.g. task or staff.
            - phases Returns when includes=details, jobs are included by default if details are included.
              - 0 
                - uuid The unique identifier of the invoice phase.
                - jobPhaseUUID The unique identifier of the associated job phase.
                - name The name of the invoice phase.
                - description The description of the invoice phase.
                - order The order of the phase in the invoice.
            - tasks Returns when includes=details, jobs are included by default if details are included. It returns a li
              - 0 
                - uuid The unique identifier for the invoice task.
                - taskUUID The unique identifier of the task as managed in organization settings.
                - jobTaskUUID The unique identifier for the job task related to the invoice.
                - invoicePhaseUUID The unique identifier for the invoice phase of the task. It can be mapped with the uuid in phases se
                - name The name of the invoice task.
                - label The label of the invoice task.
                - description A brief description of the invoice task.
                - billable Indicate if the invoice task is billable.
                - additional Indicate whether the invoice task is added directly in the invoice.
                - billableRate The billable rate for the invoice task. It only returns when Case 1: It is an actual invoice, the in
                - time The total time in minutes of the invoice task.
                - fixedPrice Indicates if the invoice task price is based on a fixed price. It is based on calculated mode if val
                - amount The total price of the invoice task.
                - tax The tax rates applied to the invoice task.
                  - 0 
                    - taxName The name of the tax applied to the invoice task.
                    - taxRate The tax rate applied to the invoice task.
                    - taxType The tax rate applied to the invoice task.
                - order The order of the invoice task.
                - createdAt The date and time when the invoice task was created.
                - updatedAt The date and time when the invoice task was last updated.
            - costs Returns when includes=details, jobs are included by default if details are included. It returns a li
              - 0 
                - uuid The unique identifier for the invoice cost.
                - jobCostUUID The unique identifier for the job cost related to the invoice.
                - costUUID The unique identifier of the cost as managed in organization settings.
                - invoicePhaseUUID The unique identifier for the invoice phase of the task. It can be mapped with the uuid in phases se
                - name The name of the invoice cost.
                - description A detailed description of the invoice cost.
                - costCode The code associated with the cost on the invoice.
                - costNote Any additional notes related to the cost on the invoice.
                - type The type of the invoice cost, e.g. service or stock.
                - quantity The quantity of the invoice cost.
                - unitCost The unit cost for of the invoice cost.
                - unitPrice The unit price of the invoice price.
                - billable Indicate whether the invoice is billable.
                - fixedPrice Indicates if the invoice cost price is based on a fixed price. It is based on calculated mode if val
                - amount The total price of the invoice cost.
                - tax The tax rates applied to the invoice cost.
                  - 0 
                    - taxName The name of the tax applied to the invoice task.
                    - taxRate The tax rate applied to the invoice task.
                    - taxType The tax rate applied to the invoice task.
                - additional Indicate whether the invoice cost is added directly in the invoice.
                - order The order of the invoice cost.
                - createdAt The date and time when the invoice cost was created.
                - updatedAt The date and time when the invoice cost was last updated.
        - notes Returns when includes=notes. It returns the list of notes included in the invoice.
          - 0 
            - uuid The unique identifier of the invoice note.
            - title The title of the invoice note.
            - phase The phase of the invoice note.
            - description A brief description of the invoice note.
            - date The date of the invoice note.
            - createdByUUID The unique identifier of the user who created the invoice note.
            - createdAt The date and time when the invoice note was created.
            - updatedAt The date and time when the invoice note was last updated.
        - payments Returns when includes=payments. It returns the list of payments included in the invoice.
          - 0 
            - date The date when the payment happened.
            - amount The amount of the payment.
            - reference The reference information of the payment.
            - accountUUID The unique identifier of the account associated with the payment. It can be mapped with the uuid in 
            - accountName The name of the account associated with the payment.
            - updatedAt The date and time when the payment was last updated.
        - createdAt The UTC date and time when the invoice was created.
        - updatedAt The UTC date and time when the invoice information was last updated.
    - total The total number of invoices returned.

########   get /v2/invoices/{UUID}
  [query] includes = jobs,details,notes,payments (default: null).
  [path] UUID = 00000000-0000-4000-8000-000000000123
  RESPONSE 200 The request was successful, and the response contains the requested data.
    - uuid The unique identifier for the invoice.
    - invoiceNumber The unique invoice number for the invoice. It is only populated when the invoice is not a draft.
    - description The description or details related to the invoice.
    - client Information about the client associated with the invoice.
      - uuid The unique identifier for the client associated with the invoice.
      - name The name of the client associated with the invoice.
      - phoneNumber The phone number of the client associated with the invoice.
      - email The email address of the client associated with the invoice.
    - contact Contact information for the invoice recipient.
      - uuid The unique identifier of the contact associated with the invoice.
      - firstName The first name of the contact associated with the invoice.
      - lastName The last name of the contact associated with the invoice.
      - phoneNumber The phone number of the contact associated with the invoice.
      - mobileNumber The mobile number of the contact associated with the invoice.
      - email The email address of the contact associated with the invoice.
    - date The date of the invoice.
    - dueDate The due date for the invoice payment.
    - sent Indicates whether the invoice has been sent to client.
    - status The status of the invoice, e.g. draft, cancelled, approved.
    - type The type of the invoice, e.g. progress invoice or final invoice.
    - mode The mode of the invoice, e.g. actual or quoted.
    - progressDate The progress date of the invoice, only the WIP on or before the progress date will be retrieved when
    - fixedPrice Indicate whether the price of the invoice is based on a fixed price. It is in calculated price if va
    - amountExTax The total amount of the invoice excluding taxes.
    - amountIncTax The total amount of the invoice including taxes.
    - amountPaid The total amount paid for the invoice.
    - datePaid The date when the invoice was paid.
    - jobs Returns when includes=jobs. It returns the list of jobs included in the invoice.
      - 0 
        - uuid The unique identifier for the job.
        - number The unique number assigned to the job.
        - name The name of the job.
        - description A brief description of the job.
        - clientOrderNumber The client's order number of the job.
        - taskInvoiceMode The mode of invoicing for the job, e.g. task or staff.
        - phases Returns when includes=details, jobs are included by default if details are included.
          - 0 
            - uuid The unique identifier of the invoice phase.
            - jobPhaseUUID The unique identifier of the associated job phase.
            - name The name of the invoice phase.
            - description The description of the invoice phase.
            - order The order of the phase in the invoice.
        - tasks Returns when includes=details, jobs are included by default if details are included. It returns a li
          - 0 
            - uuid The unique identifier for the invoice task.
            - taskUUID The unique identifier of the task as managed in organization settings.
            - jobTaskUUID The unique identifier for the job task related to the invoice.
            - invoicePhaseUUID The unique identifier for the invoice phase of the task. It can be mapped with the uuid in phases se
            - name The name of the invoice task.
            - label The label of the invoice task.
            - description A brief description of the invoice task.
            - billable Indicate if the invoice task is billable.
            - additional Indicate whether the invoice task is added directly in the invoice.
            - billableRate The billable rate for the invoice task. It only returns when Case 1: It is an actual invoice, the in
            - time The total time in minutes of the invoice task.
            - timeBreakDown The time breakdown of the invoice task. It only returns when Case 1: It is an actual invoice and the
              - 0 
                - jobTimesheetUUID The unique identifier of the job timesheet which is linked to the invoice timesheet. It only returns
                - invoiceTimesheetUUID The unique identifier of the invoice timesheet. It only returns in Case 2 and Case 3.
                - date The date of the invoice timesheet. It only returns in Case 1.
                - staffUUID The unique identifier of the staff member related to the invoice timesheet.
                - staffFirstName The first name of the staff member related to the invoice timesheet.
                - staffLastName The last name of the staff member related to the invoice timesheet.
                - invoiceBillable Indicate whether the timesheet is billable in the invoice, e.g. Yes, No, Future. It only returns in 
                - time Time in minutes of the invoice timesheet.
                - billableRate Billable rate of the invoice timesheet.
            - fixedPrice Indicates if the invoice task price is based on a fixed price. It is based on calculated mode if val
            - amount The total price of the invoice task.
            - tax The tax rates applied to the invoice task.
              - 0 
                - taxName The name of the tax applied to the invoice task.
                - taxRate The tax rate applied to the invoice task.
                - taxType The tax rate applied to the invoice task.
            - order The order of the invoice task.
            - createdAt The UTC date and time when the invoice task was created.
            - updatedAt The UTC date and time when the invoice task was last updated.
        - costs Returns when includes=details, jobs are included by default if details are included. It returns a li
          - 0 
            - uuid The unique identifier for the invoice cost.
            - jobCostUUID The unique identifier for the job cost related to the invoice.
            - costUUID The unique identifier of the cost as managed in organization settings.
            - invoicePhaseUUID The unique identifier for the invoice phase of the task. It can be mapped with the uuid in phases se
            - name The name of the invoice cost.
            - description A detailed description of the invoice cost.
            - costCode The code associated with the cost on the invoice.
            - costNote Any additional notes related to the cost on the invoice.
            - type The type of the invoice cost, e.g. service or stock.
            - quantity The quantity of the invoice cost.
            - unitCost The unit cost for of the invoice cost.
            - unitPrice The unit price of the invoice price.
            - billable Indicate whether the invoice is billable.
            - fixedPrice Indicates if the invoice cost price is based on a fixed price. It is based on calculated mode if val
            - amount The total price of the invoice cost.
            - tax The tax rates applied to the invoice cost.
              - 0 
                - taxName The name of the tax applied to the invoice task.
                - taxRate The tax rate applied to the invoice task.
                - taxType The tax rate applied to the invoice task.
            - additional Indicate whether the invoice cost is added directly in the invoice.
            - order The order of the invoice cost.
            - createdAt The UTC date and time when the invoice cost was created.
            - updatedAt The UTC date and time when the invoice cost was last updated.
    - notes Returns when includes=notes. It returns the list of notes included in the invoice.
      - 0 
        - uuid The unique identifier of the invoice note.
        - title The title of the invoice note.
        - phase The phase of the invoice note.
        - description A brief description of the invoice note.
        - date The UTC date of the invoice note.
        - createdBy The user who created the invoice note.
          - uuid The unique identifier of the staff who created the invoice note.
          - firstName The first name of the staff who created the invoice note.
          - lastName The last name of the staff who created the invoice note.
        - createdAt The UTC date and time when the invoice was created.
        - updatedAt The UTC date and time when the invoice was last updated.
    - payments Returns when includes=payments. It returns the list of payments included in the invoice.
      - 0 Placeholder description.
        - date The date when the payment happened.
        - amount The amount of the payment.
        - reference The reference information of the payment.
        - accountUUID The unique identifier of the account associated with the payment. It can be mapped with the uuid in 
        - accountName The name of the account associated with the payment.
        - createdAt The UTC date and time when the payment was last updated.
        - updatedAt The UTC date and time when the payment was last updated.
    - createdAt The UTC date and time when the invoice was created.
    - updatedAt The UTC date and time when the invoice information was last updated.

########   GET /v2/{invoiceUUID}/costs
  [path] invoiceUUID = 00000000-0000-4000-8000-000000000123
  RESPONSE 200 The request was successful, and the response contains the requested data.
    - data An object containing detailed information about the individual cost item, including pricing, quantit
      - 0 
        - uuid The unique identifier for the specific cost record.
        - jobUUID The unique identifier for the job or project associated with the cost.
        - jobCostUUID The unique identifier for the job cost associated with the cost.
        - costUUID The unique identifier for the cost as managed in the cost admin.
        - phase The phase or stage of the job to which the cost is attributed.
          - uuid The unique identifier for the specific phase.
          - name The name or title of the phase.
        - supplier The name or identifier of the supplier associated with the cost.
          - uuid The unique identifier for the supplier.
          - name The name of the supplier.
        - name The name or title of the cost item.
        - description A detailed explanation or notes related to the cost item.
        - costCode A code representing the cost category or classification used for accounting or tracking.
        - costNote Additional notes or comments related to the cost item.
        - type The category or classification of the cost item.
        - quantity The total number of units associated with the cost line item.
        - unitPrice The price per individual unit, before taxes and discounts are applied.
        - unitCost The cost per individual unit before taxes and adjustments.
        - billable Indicates whether the cost is billable to the client. Returns true if billable, false otherwise.
        - fixedPrice Indicates a fixed price amount for the cost item, irrespective of quantity.
        - amount The total cost amount for the line item excluding tax.
        - tax 
          - taxName The name of the tax applied to the cost line item.
          - taxRate The percentage rate applied to the cost item to calculate the applicable tax.
          - taxType The classification or category of tax applied, such as VAT, GST, or sales tax.
        - additional Indicate whether the cost is additional added in the invoice.
        - order The sequence number representing the position of the cost item within the invoice costs list, used t
        - createdAt The UTC timestamp indicating when the invoiced cost was created.
        - updatedAt The UTC timestamp indicating when the invoiced cost was last updated.
    - total The request was successful and the response contains the requested data.

########   get /v2/jobs
  [query] client = 00000000-0000-4000-8000-000000000123
  [query] staff = 00000000-0000-4000-8000-000000000123
  [query] updatedSince = 2025-07-11
  [query] deletedSince = 2025-07-11
  [query] createdFrom = 2025-07-11
  [query] createdTo = 2025-07-11
  [query] status = standard,completed
  [query] includes = custom-fields, tasks, costs, notes, documents, staff, phases, milestones, quotes, invoices, purchase-orders
  [query] page = 51
  [query] pageSize = 16
  [query] sort = created
  [query] order = desc
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data 
      - 0 
        - uuid The unique identifier for the job.
        - jobNumber The number of the job.
        - name The name of the job.
        - clientUUID The unique identifier of the associated client.
        - clientContactUUID The unique identifier of the associated client contact.
        - description The description of the job.
        - clientOrderNumber The dlient order number of the job.
        - budget The budget of the job.
        - jobStatusUUID The unique identifier of the job status maintained in the job settings.
        - jobCategoryUUID The unique identifier of the job category maintained in the job settings.
        - priority The priority of the job, returns Low, Normal, High, Immediate.
        - taskInvoiceRate The task invoice mode of the job, reflecting the job financial settings, returns staff or task.
        - excludeEstimatedBillings Indicate whether the job is excluded from estimated billings.
        - estimatedBillings The cached estimated billings amount of the job. Job estimated billing is calculated based on actual
        - capacityReducing Indicate whether the job is capacity reducing.
        - clientManagerUUID The unique identifier of the job's client manager.
        - jobManagerUUID The unique identifier of the job's job manager.
        - startDate The start date of the job.
        - dueDate The due date of the job.
        - completedDate The completed date of the job.
        - customFields Returns when includes=custom-fields.
          - 0 
            - uuid The unique identifier of the job custom field.
            - name The name of the job custom field.
            - value The value of the job custom field.
        - tasks Returns when includes=tasks.
          - 0 
            - uuid The unique identifier of the job task.
            - taskUUID The unique identifier of the task.
            - name The name of the job task.
            - label The label of the job task.
            - phaseUUID The unique identifier of the job task's phase.
            - description The description of the job task.
            - billable Indicate whether the job task is billable.
            - customBillableRate The custom billable rate of the task for the job. It is only valid when the task invoice mode is Tas
            - completed Indicate whether the job task has been completed.
            - startDate The start date of the job task.
            - dueDate The due date of the job task.
            - estimatedMinutes The estimated time in minutes of the job task.
            - actualMinutes The actual time in minutes of the job task.
            - staff 
              - 0 
                - uuid 
                - allocatedTime 
            - customFields Returns when includes=custom-fields is also included.
              - 0 
                - uuid The unique identifier of the job task custom field.
                - name The name of the job task custom field.
                - value The value of the job task custom field.
            - createdAt The UTC date time when the job task was created.
            - updatedAt The UTC date time when the job task was last updated.
        - costs Returns when includes=costs. Only most recent 1000 costs sorting by created_at will be returned. For
          - 0 
            - uuid The unique identifier of the job cost.
            - name The name of the job cost.
            - costCode The cost code of the job cost.
            - costUUID The unique identifier of the cost.
            - date The date of the job cost.
            - quantity The quantity of the job cost.
            - note The note of the job cost.
            - type The type of the job cost (service or stock).
            - billable Indicate whether the job cost is billable.
            - actual Indicate whether the job cost is an actual cost. It is an estimate cost if value is false.
            - unitCost The unit cost of the job cost.
            - unitPrice The unit price of the job cost.
            - supplierUUID The unique identifier of the job cost's supplier.
            - phaseUUID The unique identifier of the job cost's phase. It can be mapped with the UUID in phases section.
            - customFields Returns when includes=custom-fields is also included.
              - 0 
                - uuid The unique identifier of the job cost custom field.
                - name The name of the job cost custom field.
                - value The value of the job cost custom field.
            - createdAt The UTC date and time when the job cost was created.
            - updatedAt The UTC date and time when the job cost was created.
        - notes Returns when includes=notes.
          - 0 
            - uuid The unique identifier of the job note.
            - title The title of the job note.
            - phaseUUID The unique identifier of the job note's phase. It can be mapped with the UUID in phases section.
            - description The description of the job note.
            - date The date of the job note.
            - createdByUUID The unique identifier of the staff who created the job note.
            - createdAt The UTC date and time when the job note was created.
            - updatedAt The UTC date and time when the job note was last updated.
        - documents Returns when includes=documents.
          - 0 
            - uuid The unique identifier of the job document.
            - title The title of the job document.
            - fileName The file name of the job document.
            - fileSize The file size of the job document.
            - note The note of the job document.
            - phaseUUID The unique identifier of the phase for the job document. It can be mapped with the UUID in phases se
            - downloadURL The download URL of the job document.
            - uploadedByUUID The unique identifier of the staff who uploaded the job document.
            - createdAt The UTC date and time when the job document was created.
            - updatedAt The UTC date and time when the job document was last updated.
        - staffAssigned Returns when includes=staff.
          - 0 
            - uuid The unique identifier of the staff who is assigned to the job.
            - customBillableRate The custom billable rate of the staff for the job. It is only valid when the task invoice mode is St
        - phases Returns when includes=phases.
          - 0 
            - uuid The unique identifier of the job phase.
            - name The name of the job phase.
            - description The description of the job phase.
            - createdAt The UTC date and time when the job phase was created.
            - updatedAt The UTC date and time when the job phase was last updated.
        - milestones Returns when includes=milestones.
          - 0 
            - name The name of the milestone.
            - date The date of milestone.
            - phaseUUID The unique identifier of the milestone's phase. It can be mapped with the UUID in phases section.
            - completed Indicate whether the milestone is completed.
        - quotes Returns when includes=quotes.
          - 0 
            - uuid The unique identifier of the quote.
            - clientUUID The unique identifier of the client associated with the quote.
            - contactUUID The unique identifier of the client contact associated with the quote.
            - number The number of the quote.
            - name The name of the quote.
            - type The type of the quote, returns quote or estimate.
            - status The status of the quote, returns draft, issued, accepted, declined, revised
            - isMasterQuote Indicate whether it is a master quote of the job.
            - validFrom The date from when the quote is valid.
            - validTo The date to when the quote is valid.
            - salesPersonUUID The unique identifier of the sales person for the quote.
            - budget The budget of the quote.
            - amountExTax The amount excluding tax for the quote.
            - amountIncTax The amount including tax for the quote.
            - customFields Returns when includes=custom-fields is also included.
              - 0 
                - uuid The unique identifier of the quote custom field.
                - name The name of the quote custom field.
                - value The value of the quote custom field.
            - createdAt The UTC date and time when the quote was created.
            - updatedAt The UTC date and time when the quote was last updated.
        - invoices Returns when includes=invoices.
          - 0 
            - uuid The unique identifier of the invoice.
            - clientUUID The unique identifier of the client associated with the invoice.
            - contactUUID The unique identifier of the client contact associated with the invoice.
            - number The number of the invoice.
            - clientOrderNumber The client order number of the invoice.
            - date The date of the invoice.
            - dueDate The due date of the invoice.
            - datePaid The date when the invoice is paid.
            - status The status of the invoice, returns draft, approved.
            - amountExTax The invoice amount excluding tax.
            - amountIncTax The invoice amount including tax.
            - amountPaid The amount already paid for the invoice.
            - createdAt The UTC date and time when the invoice was created.
            - updatedAt The UTC date and time when the invoice was last updated.
        - purchaseOrders Returns when includes=purchase-orders.
          - 0 
            - uuid The unique identifier of the purchase order.
            - number The number of the purchase order.
            - supplierUUID The unique identifier of the supplier associated with the purchase order.
            - date The date of the purchase order.
            - status The general status of the purchase order, returns draft, issued, cancelled
            - receivingStatus The receiving status of the purchase order, returns awaiting, partial, full
            - billingStatus The billing status of the purchase order, returns awaiting, partial, full
            - amountExTax The amount of the purchase order excluding tax.
            - amountIncTax The amount of the purchase order including tax.
            - createdAt The UTC date and time when the purchase order was created.
            - updatedAt The UTC date and time when the purchase order was last updated.
        - createdAt The UTC date and time when the job was created.
        - updatedAt The UTC date and time when the job was last updated.
        - deletedAt The UTC date and time when the job was deleted.
    - total The total number of jobs returned.

########   GET /v2/jobs/tasks
  [query] name = task1
  [query] label = T1
  [query] jobUUID = 00000000-0000-4000-8000-000000000123
  [query] staffUUID = 00000000-0000-4000-8000-000000000123
  [query] taskUUID = 00000000-0000-4000-8000-000000000123
  [query] updatedSince = 2025-04-07
  [query] startDateFrom = 2024-05-07
  [query] startDateTo = 2025-11-15
  [query] dueDateFrom = 2025-02-01
  [query] dueDateTo = 2025-02-28
  [query] completed = true
  [query] includes = custom-fields,notes,to-dos,timesheets
  [query] page = 1
  [query] pageSize = 100
  [query] sort = created
  [query] order = asc
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data 
      - 0 The first item in the list of tasks returned in the response, typically representing a single task o
        - uuid The unique identifier of the job task.
        - taskUUID The unique identifier of the associated task of the job task.
        - job 
          - uuid The unique identifier of the job which the job task belongs to.
          - jobNumber The number of the job which the job task belongs to.
          - jobName The name of the job which the job task belongs to.
        - name The task name of the job task.
        - label The label of the job task.
        - phase 
          - uuid The unique identifier of the phase of the job task.
          - name The name of the phase of the job task.
        - description The description of the job task.
        - billable Indicate whether the job task is billable.
        - customBillableRate The job custom rate of the job task when the task invoice rate is task billable rate.
        - completedAt The date when the job task was completed.
        - startDate The start date of the job task.
        - dueDate The due date of the job task.
        - estimatedMinutes The estimated time in minutes of the job task.
        - actualMinutes The actual time in minutes of the job task.
        - order The order of the job task.
        - staff List the staff allocated to the job task.
          - 0 
            - uuid The unique identifier of the staff.
            - firstName The first name of the staff.
            - lastName The last name of the staff.
            - allocatedTime The allocated time in minutes of the staff for the job task.
        - customFields Returns when includes=custom-fields.
          - 0 
            - uuid The unique identifier of the custom field.
            - name The name of the custom field.
            - value The value of the custom field.
        - notes Returns when includes=notes.
          - 0 
            - uuid The unique identifier of the job task note.
            - title The title of the job task note.
            - description The description of the job task note.
            - date The date of the job task note.
            - createdBy 
              - uuid The unique identifier of the staff who created the job task note.
              - firstName The first name of the staff who created the job task note.
              - lastName The last name of the staff who created the job task note.
            - comments 
              - 0 
                - createdBy 
                  - uuid The unique identifier of the staff who added comment in the job task note.
                  - firstName The first name of the staff who added comment in the job task note.
                  - lastName The last name of the staff who added comment in the job task note.
                - comment The detail of the comment.
                - createdAt The timestamp indicating when the comment was created.
                - updatedAt The timestamp indicating when the comment was last updated.
            - createdAt The timestamp indicating when the job task note was created.
            - updatedAt The timestamp indicating when the job task note was last updated.
        - to-dos (array) Returns when includes=to-dos.
          - 0 
            - uuid The unique identifier of the job task to-do item.
            - name The name of the job task to-do item.
            - order The order of the job task to-do item.
            - completed Indicate whether the job task to-do item was completed.
            - completedBy 
              - uuid The unique identifier of the staff who completed the job task to-do item.
              - firstName The first name of the staff who completed the job task to-do item.
              - lastName The last name of the staff who completed the job task to-do item.
            - completedDate The date when the job task to-do item was completed.
            - createdAt The timestamp indicating when the job task to-do item was created.
            - updatedAt The timestamp indicating when the job task to-do item was last updated.
        - timesheets Returns when includes=timesheets. It only returns 1000 most recent records, sorted by createdAt desc
          - 0 
            - uuid The unique identifier of the timesheet.
            - staff 
              - uuid The unique identifier of the staff for the timesheet.
              - firstName The first name of the staff for the timesheet.
              - lastName The last name of the staff for the timesheet.
            - date The date of the timesheet.
            - minutes The time in minutes of the timesheet.
            - startTime The start time of the timesheet. It only returns when it's available.
            - finishTime The finish time of the timesheet. It only returns when it's available.
            - note The note of the timesheet.
            - billable Indicate whether the timesheet is billable.
            - customFields Returns when includes=custom-fields.
              - 0 
                - uuid The unique identifier of the timesheet custom field.
                - name The name of the timesheet custom field.
                - value The value of the timesheet custom field.
            - createdAt The timestamp indicating when the timesheet was created.
            - updatedAt The timestamp indicating when the timesheet was last updated.
        - createdAt The timestamp indicating when the job task was created.
        - updatedAt The timestamp indicating when the job task was updated.
    - total The total number of job tasks returned.

########   GET /v2/clients
  [query] name = test
  [query] page = 1
  [query] pageSize = 10
  [query] updatedSince = 2024-11-15
  [query] status = active
  [query] includes = addresses,contacts,contact-details,billing-details,client-groups,client-relationships,custom-fields,notes,documents
  [query] sort = created
  [query] order = asc
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data 
      - 0 
        - uuid The unique identifier of the client.
        - name The name of the client. When business structure is individual, the name is first name + last name.
        - exportCode The export code of the client.
        - clientManagerUUID The unique identifier of the client's client manager.
        - jobManagerUUID The unique identifier of the client's job manager.
        - referralSource The referral source of the client.
        - prospect Indicate whether the client is a prospect. The client is a prospect if it has leads and no won leads
        - archived Indicate whether the client is archived.
        - favourite Indicate whether the client is marked as favourite.
        - addresses Returns when includes=addresses.
          - 0 
            - type The type of the address, e.g. postal or billing.
            - default Indicate whether this is the default address for the client.
            - address The street address.
            - city The city of the address.
            - state The state of the address.
            - postalCode The postal code of the address.
            - country The country of the address
        - contacts Returns when includes=contacts, only active contacts are returned.
          - 0 
            - uuid The unique identifier of the contact.
            - salutation The salutation of the contact.
            - firstName The first name of the contact.
            - lastName The last name of the contact.
            - position The position of the contact.
            - primary Indicate whether the contact is primary contact for the client.
            - includeInEmails Indicate whether the contact needs to be included in the cc list in the email for the client.
            - archived Indicate whether the contact has been archived.
        - contactDetails Return when includes=contact-details.
          - email The email address of the client.
          - phone The phone number of the client.
          - fax The fax number of the client.
          - website The website of the client.
        - billingDetails Return when includes=billing-details.
          - businessStructureUUID The unique identifier of business structure of the client. It can be mapped with uuid in GET /busine
          - clientTypeUUID The unique identifier of client type of the client. It can be mapped with uuid in GET /clientTypes/ 
          - balanceDate The balance date of the client.
          - markup The markup percentage of the client. It is derived from the markup hierarchy in WorkflowMax, details
          - zeroRatedTaxRate Only return when the zero-rated tax is ticked for the client.
            - taxName The name of the zero rated tax.
            - rate The rate of the zero rated tax.
          - invoiceDueDate The custom payment term of the client.
          - billingClientUUID The unique identifier of the client whose billing details is used for this client. It only returns w
          - customRates List out all the tasks with custom rates for the clients.
            - 0 
              - taskUUID The unique identifier of the task that the client has custom rate. It can be mapped with uuid in GET
              - billableRate The custom billable rate of the task for the client.
          - taxNumbers List out all the tax numbers associated with the client. The valid tax numbers are subject to the re
            - 0 
              - name The name of the tax
              - number The number of the tax.
        - clientGroups Return when includes=client-groups
          - 0 
            - uuid The unique identifier of the group which the client belongs to.
            - name The name of the group which the client belongs to.
            - taxable Indicate whether the group is taxable.
        - clientRelationships Return when includes=client-relationships
          - 0 
            - uuid The unique identifier of the client relationship.
            - relatedClientUUID The unique identifier of the related client in this client relationship.
            - type The relationship type of the client relationship.
            - startDate The start date of the client relationship.
            - endDate The end date of the client relationship.
        - notes Returns when includes=notes.
          - 0 
            - uuid The unique identifier of the client note.
            - title The title of the client note.
            - phase The phase of the client note.
            - description The description of the client note.
            - date The UTC date of the client note.
            - createdByFirstName The first name of the staff who created the client note.
            - createdByLastName The last name of the staff who created the client note.
            - createdAt The UTC date and time when the client note was created.
            - updatedAt The UTC date and time when the client was last updated.
        - documents Returns when includes=documents.
          - 0 
            - uuid The unique identifier of the client document.
            - title The title of the client document.
            - fileName The file name of the client document.
            - fileSize The file size of the client document.
            - note The note detail of the client document.
            - phase The phase of the client document.
            - downloadURL The download URL of the client document.
            - uploadedByFirstName The first name of the staff who uploaded the client document.
            - uploadedByLastName The last name of the staff who uploaded the client document.
            - createdAt The UTC date and time when the client document was created.
            - updatedAt The UTC date and time when the client document was last updated.
        - customFields Returns when includes=custom-fields.
          - 0 
            - uuid The unique identifier of the client custom field.
            - name The name of the client custom field.
            - value The value of the client custom field.
        - createdAt The UTC date and time when the client was created.
        - updatedAt The UTC date and time when the client was last updated
    - total 

########   get /v2/staff
  [query] updatedSince = 2025-07-11
  [query] status = active
  [query] includes = contact-details,custom-task-rates,historic-rates (default: null).
  [query] page = 73
  [query] pageSize = 13
  [query] sort = created
  [query] order = desc
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data The main data object containing information about the staff member.
      - 0 
        - uuid The unique identifier of the staff member.
        - firstName The first name of the staff member.
        - lastName The last name of the staff member.
        - currentlyWorking Indicates if the staff member is currently working.
        - baseRate The base rate for the staff member.
        - billableRate The billable rate for the staff member.
        - director Indicates if the staff member is a director.
        - freeEarner Indicates if the staff member is a free earner.
        - fullTimeEquivalent The full-time equivalent status of the staff member.
        - payrollCode The payroll code assigned to the staff member.
        - notes Additional notes or comments related to the staff member.
        - role The role's unique identifier of the staff member. It can be mapped with uuid from GET /roles/ endpoi
        - team List the teams which the staff belongs to.
          - 0 
            - uuid The unique identifier of the team
            - name The name of the team
        - contactDetails Details of the contact information for the staff member.
          - email The email address associated with the staff member.
          - mobile The mobile phone number of the staff member.
          - phone The phone number of the staff member.
          - address The address of the staff member.
        - customTaskRates The custom task rates set for the staff member.
          - 0 A placeholder parameter with the value of 0.
            - taskUUID The unique identifier for the task associated with the staff member.
            - baseRate The custom base rate for the staff member with the task.
            - billableRate The custom billable rate for the staff member with the task.
            - createdAt The UTC date and time when the staff task custom rate was created.
            - updatedAt The UTC date and time when the staff task custom rate was last updated.
          - 1 
            - taskUUID The unique identifier for the task associated with the staff member.
            - baseRate The base rate of the staff member.
            - billableRate The billable rate of the staff member.
        - historicRates The historical rates associated with the staff member.
          - 0 
            - appliedUpToDate The date up to which the staff member's historical rate has been applied.
            - billableRate The historical billable rate of the staff member.
        - capacity The capacity setting of the staff member.
          - productivityRate The productivity percentage of the staff.
          - monday The capacity of the staff on Monday.
          - tuesday The capacity of the staff on Tuesday.
          - wednesday The capacity of the staff on Wednesday.
          - thursday The capacity of the staff on Thursday.
          - friday The capacity of the staff on Friday.
        - createdAt The UTC date and time when the staff member was created.
        - updatedAt The UTC date and time when the staff information was last updated.
        - deletedAt The UTC date and time when the staff member was deleted.
    - total The total number of staff returned.

########   get /v2/tasks
  [query] name = Consulting
  [query] updatedSince = 2025-07-11
  [query] status = active
  [query] includes = custom-client-rates,custom-staff-rates,historic-rates
  [query] page = 45
  [query] pageSize = 16
  [query] sort = updated
  [query] order = asc
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data Contains additional data related to the task.
      - 0 Unspecified parameter within the task data.
        - uuid The unique identifier of the task.
        - name The name of the task.
        - description The detailed description of the task.
        - baseRate The base rate set for the task.
        - billableRate The billable rate set for the task.
        - exportCode Code used for exporting the task data.
        - trackingCategories 
          - 0 
            - name The name of the tracking category
            - option The value of the tracking category
        - taxes 
          - 0 
            - name 
            - rate 
        - customClientRates Contains custom rates specific to the client for the task.
          - 0 
            - clientUUID The unique identifier of the client with a custom rate applied to the task.
            - billableRate The custom billable rate applied to the task for this client.
        - customStaffRates Custom rates assigned to the staff member for the task.
          - 0 Unspecified parameter within the task data.
            - staffUUID Unique identifier for the staff member assigned to the task.
            - baseRate The custom base rate applied to the task for this staff member.
            - billableRate The custom billable rate applied to the task for this staff member.
        - historicRates Records historical rates related to the task.
          - 0 Unspecified parameter within the task data.
            - appliedUpTo The date up to which the historical rate has been applied.
            - billableRate The historical billable rate for the task.
        - incomeAccount The income account associated with the task.
        - createdAt The UTC date and time when the task was created.
        - updatedAt The UTC date and time when the task was last updated.
        - deletedAt The UTC date and time when the task was deleted.
    - total The total number of tasks returned.

########   GET /job-status
  [query] updatedSince = 2025-07-11
  [query] page = 73
  [query] pagesize = 13
  [query] sort = updated
  [query] order = asc
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data 
      - 0 
        - uuid The unique identifier of the job status.
        - name The name of the job status.
        - type The type of the job status.
        - showInMyJobs Indicate whether the job status is displayed in My Jobs widget.
        - showInSchedule Indicate whether the job with this status is displayed in Schedule page.
        - lockCosts Indicate whether this job status would prevent job costs updating.
        - lockTimesheets Indicate whether this job status would prevent job timesheets updating.
        - createdAt The UTC date and time when the job status was created.
        - updatedAt The UTC date and time when the job status was last updated.
    - total The total number of statues returned.

########   get /v2/job-categories
  [query] status = active
  [query] updatedSince = 2024-01-01
  [query] page = 1
  [query] pageSize = 100
  [query] order = None
  [query] sort = created
  RESPONSE 200 The request was successful and the response contains the requested data.
    - data 
      - 0 
        - uuid The unique identifier of the job category.
        - name The name of the job category.
        - description A brief description of the job category.
        - incomeAccount The income account associated with the job category.
        - costOfSaleAccount The cost of sale account associated with the job category.
        - createdAt The UTC date and time when the job category was created.
        - updatedAt The UTC date and time when the job category was last updated.
        - deletedAt The UTC date and time when the job category was deleted.
    - total The total number of job categories returned.

########    /

########    /
```
