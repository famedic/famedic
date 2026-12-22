<?php

namespace App\Jobs;

use App\Exports\CustomersWithPatientsExport;
use App\Models\User;
use App\Notifications\SpreadsheetExportReady;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Storage;
use Maatwebsite\Excel\Facades\Excel;

class ProcessCustomersWithPatientsSpreadsheetExport implements ShouldQueue
{
    use Queueable;

    public $timeout = 1200;

    public function __construct(public User $user, public array $filters = []) {}

    public function handle(): void
    {
        $stamp = localizedDate(now());
        $fileName = 'customers/exports/'.$this->user->email.'/clientes y pacientes '.$stamp->format('jS M g.i').strtolower($stamp->format('A')).'.xlsx';

        Excel::store(new CustomersWithPatientsExport($this->filters), $fileName);

        $downloadLink = Storage::temporaryUrl($fileName, now()->addMinutes(120));

        $this->user->notify(new SpreadsheetExportReady($downloadLink));
    }
}
