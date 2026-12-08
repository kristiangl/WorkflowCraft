# Clients

Managers and administrators open **Clients** in the sidebar. Staff do not see the client list, though they see a job's client name.

## Client records

| Field | Rules |
| --- | --- |
| Name | Required. Unique ignoring case, so "Acme" and "ACME" cannot both exist. |
| Email, phone, website | Optional. |
| ABN | Optional. 11 digits, checked with the ABR checksum. Spaces are removed. |
| ACN | Optional. 9 digits. |

The client page lists the client's jobs and invoices. Search on the client list matches name, email or any contact's name.

## Contacts

Add as many contacts as you need: name, position, email, phone and mobile. Pick a contact on a job to address the invoice to them. Their name, salutation and addressee are available as [template fields](../reference/template-fields.md#contact).

## Addresses

A client can have a **postal** and a **physical** address (line, city, state, postcode, country). Invoices use the postal address and fall back to the physical one. A country of Australia is left off printed addresses.

## Custom fields

Custom fields on clients and jobs come from the [WorkflowMax import](../admin/workflowmax-import.md). They show on the client and job pages, can be printed in templates as `ClientCustom <name>` and `JobCustom <name>`, and are kept when you import again. There is no screen yet for defining new ones.

## Creating clients

Create a client from **Clients → New client**, or simply type a new name when creating a job. A client created from a job has only a name until you fill in the rest.
