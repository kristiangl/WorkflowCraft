<?php

namespace Tests\Concerns;

use ZipArchive;

/** A small, made-up WorkflowMax organisation export that touches every imported file. */
trait WorkflowMaxExport
{
    /** @param array<string, string> $replace CSV files to replace or add, keyed by name without .csv */
    protected function export(array $replace = []): string
    {
        $files = [
            'clients' => "Id,Name,Email,Phone,ABN/WPN,Zero Rated GST,TFN\nc1,Example client,accounts@client.test,08 9000 0000,51 824 753 556,=\"1\",\n",
            'client_addresses' => "Id,Client Id,Type,Address/Mailing Line 1,Address/Mailing City,Address/Mailing State,Address/Mailing Postcode,Address/Mailing Country\n"
                ."ad1,c1,Physical,1 Hay St,Perth,WA,6000,Australia\n",
            'contacts' => "Id,First Name,Last Name,Name,Position,Email\nk1,Pat,Lee,Pat Lee,Director,pat@client.test\n",
            'client_contact' => "Client Id,Contact Id\nc1,k1\n",
            'staff' => "Id,First Name,Last Name,Email,Base Rate\nu1,Sam,Jones,sam@example.test,=\"45\"\n",
            'custom_fields' => "Id,Name,Dropdown List Options,Type,Usage - Client,Usage - Job\nf1,Stage,,Text Input,=\"1\",=\"1\"\n",
            'client_custom_field_values' => "Custom Field Id,Client ID,Value\nf1,c1,Client stage\n",
            'job_custom_field_values' => "Custom Field Id,Job ID,Value\nf1,j1,Stage A\nf1,j1,\n",
            'job_categories' => "Id,Name\ncat1,Commercial\n",
            'job_statuses' => "Id,Name\ns1,In Progress\n",
            'jobs' => "Id,Name,Job No,Client Manager,Job Manager,Client,Contact,Category,Status,Client Order Number,Description,Budget,Start Date (DD/MM/YYYY),Due Date (DD/MM/YYYY),Completed Date (DD/MM/YYYY)\n"
                ."j1,Fit-out,J-100,u1,u1,c1,k1,cat1,s1,PO-77,Full fit-out,=\"5000.0000\",2024-01-01,2024-06-30,\n",
            'job_phases' => "Id,Job Id,Name,Description\np1,j1,Design,Concept work\n",
            'tasks' => "Id,Name,Base Rate,Billable Rate\nt1,Drafting,=\"40\",=\"150\"\n",
            'job_tasks' => "Id,Job Id,Task Id,Label,Custom Rate,Estimated Minutes,Billable,Completed\na1,j1,t1,,,=\"600\",=\"1\",=\"0\"\n",
            'job_staff' => "Organization User Id,Job Id,Custom Rate\nu1,j1,\n",
            'job_task_staff' => "Organization User Id,Job Task Id,Allocated Minutes\nu1,a1,=\"300\"\n",
            'job_notes' => "Job Id,Job Task Id,Job Folder Id,Organization User Id,Title,Note,Created At\nj1,,,,Kick-off,Met the client,2024-01-02 09:00:00\n",
            'job_costs' => "Description,Notes,Date,Unit Cost,Unit Price,Billable,Quantity,Job Id\n"
                ."Credit applied,,2024-02-01,=\"0\",=\"200\",=\"1\",=\"-1\",j1\n"
                ."Unbilled credit,,2024-02-02,=\"0\",=\"300\",=\"1\",=\"-1\",j1\n",
            'invoices' => "Id,Client Id,Contact Id,Invoice Number,Invoice Description,Invoice Date,Invoice Due Date,Is Cancelled,Invoice Type Name,Invoice Mode,Approved Amount,Approved Amount Tax\n"
                ."i1,c1,k1,2024-0001,Stage 1,2024-02-01,2024-02-15,=\"0\",Progress Invoice,Actual,=\"1000\",=\"100.01\"\n"
                ."i2,c1,k1,2024-0002,Stage 2,2024-03-01,2024-03-15,=\"0\",Progress Invoice,Actual,=\"100\",=\"10\"\n"
                ."i3,c1,k1,2024-0003,Cancelled,2024-03-02,2024-03-16,=\"1\",Progress Invoice (Cancelled),Actual,=\"50\",=\"5\"\n",
            'invoice_job' => "Invoice Id,Job Id\ni1,j1\ni2,j1\ni3,j1\n",
            'invoice_task' => "Task Id,Invoice Id,Invoice Task Description,Time,Billable Rate,Final Amount,Tax Rate1,Label,Job Id,Job Task Id\n"
                ."t1,i1,,=\"480\",=\"150\",=\"1200\",=\"10\",,j1,a1\n"
                ."t1,i2,,=\"40\",=\"150\",=\"100\",=\"10\",,j1,a1\n"
                ."t1,i3,,=\"20\",=\"150\",=\"50\",=\"10\",,j1,a1\n",
            'invoice_costs' => "Invoice ID,Invoice Cost Description,Invoice Cost Notes,Quantity,Unit Price,Final Amount,Tax Rate1,Job ID\n"
                ."i1,Credit applied,,=\"-1\",=\"200\",=\"-200\",=\"10\",j1\n"
                ."i1,Printing,,=\"1\",=\"0\",=\"0\",=\"0\",j1\n",
            'payments' => "Invoice ID,Date,Amount,Reference\ni1,2024-02-10,=\"600\",Bank\ni1,2024-02-20,=\"500.01\",Bank\ni2,2024-03-05,=\"55\",Part\n",
            'job_timesheets' => "Id,Job No,Task Name,Staff,Date (DD/MM/YYYY),Time (Duration),Note,Billable\ne1,j1,a1,u1,2024-01-03,=\"60\",Drafting,=\"1\"\n",
            'lead_stages' => "Id,Name\nl1,Lead\n",
        ];
        $files = array_replace($files, $replace);
        $path = tempnam(sys_get_temp_dir(), 'workflowcraft-full-import-');
        $archive = new ZipArchive;
        $archive->open($path, ZipArchive::OVERWRITE);
        foreach ($files as $name => $contents) {
            $archive->addFromString($name.'.csv', $contents);
        }
        $archive->close();

        try {
            return file_get_contents($path);
        } finally {
            unlink($path);
        }
    }
}
