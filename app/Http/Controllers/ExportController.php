<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Deal;
use App\Services\ClientFilter;
use App\Services\DealFilter;
use App\Services\SheetWriter;
use App\Support\Format;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Excel exports, for the admin only. They use the same filters as the page they start from. */
class ExportController extends Controller
{
    public function __construct(private SheetWriter $writer) {}

    public function clients(Request $request, ClientFilter $filter): StreamedResponse
    {
        Gate::authorize('export', Client::class);

        $columns = [
            'Name' => 'text', 'Company' => 'text', 'Phone' => 'text', 'WhatsApp number' => 'text', 'Email' => 'text', 'City' => 'text',
            'Address' => 'text', 'Source' => 'text', 'Status' => 'text', 'Owner' => 'text', 'Notes' => 'text', 'Date added' => 'date',
        ];
        $rows = $filter->query($request, $request->user())->with('owner')->lazy(500)->map(fn (Client $client) => [
            $client->name, $client->company, $client->phone, $client->whatsapp, $client->email, $client->city,
            $client->address, $client->source, $client->status->value, $client->owner->name, $client->notes,
            Format::local($client->created_at)->startOfDay(),
        ]);

        return $this->writer->download($this->filename('clients'), $columns, $rows);
    }

    public function deals(Request $request, DealFilter $filter): StreamedResponse
    {
        Gate::authorize('export', Deal::class);

        $columns = [
            'Deal' => 'text', 'Client' => 'text', 'Company' => 'text', 'Phone' => 'text', 'Value (INR)' => 'number', 'Stage' => 'text',
            'Owner' => 'text', 'Expected close date' => 'date', 'Next action' => 'text', 'Next action date' => 'datetime',
            'Closed on' => 'date', 'Lost reason' => 'text', 'Date added' => 'date',
        ];
        $rows = $filter->query($request, $request->user())->with('client', 'owner')->orderBy('id')->lazy(500)->map(fn (Deal $deal) => [
            $deal->title, $deal->client->name, $deal->client->company, $deal->client->phone, $deal->value, $deal->stage->value,
            $deal->owner->name, $deal->expected_close_date, $deal->next_action,
            $deal->next_action_at ? Format::local($deal->next_action_at) : null,
            $deal->closed_at ? Format::local($deal->closed_at)->startOfDay() : null,
            $deal->lost_reason, Format::local($deal->created_at)->startOfDay(),
        ]);

        return $this->writer->download($this->filename('deals'), $columns, $rows);
    }

    private function filename(string $name): string
    {
        return $name.'-'.Format::now()->format('Y-m-d').'.xlsx';
    }
}
