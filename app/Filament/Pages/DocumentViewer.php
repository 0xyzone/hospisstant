<?php

namespace App\Filament\Pages;

use App\Models\Document;
use App\Models\DocumentRelationship;
use App\Services\Document\DocumentRelationshipService;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Computed;
use UnitEnum;

class DocumentViewer extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = 'Document Workflow';

    protected static ?string $navigationLabel = 'Document Viewer';

    protected static ?int $navigationSort = 3;

    protected string $view = 'filament.pages.document-viewer';

    public ?int $documentId = null;

    public string $activeVersion = 'processed'; // processed, original, print_ready

    public static function canAccess(): bool
    {
        return auth()->user()?->can('documents.view') ?? false;
    }

    public function mount(): void
    {
        $docId = request('document');
        if ($docId) {
            $this->documentId = (int) $docId;
        } else {
            $this->documentId = Document::query()->latest()->value('id');
        }
    }

    public function switchDocument(int $id): void
    {
        $this->documentId = $id;
    }

    #[Computed]
    public function document(): ?Document
    {
        if (! $this->documentId) {
            return null;
        }

        return Document::with([
            'patient',
            'hospital',
            'encounter.hospital',
            'category',
            'originalFile',
            'processedFile',
            'printReadyFile',
            'latestOcrResult',
            'extraction',
        ])->find($this->documentId);
    }

    #[Computed]
    public function encounterDocuments(): Collection
    {
        $doc = $this->document;
        if (! $doc || ! $doc->encounter_id) {
            return collect();
        }

        return Document::with('category')
            ->where('encounter_id', $doc->encounter_id)
            ->where('id', '!=', $doc->id)
            ->orderBy('document_date')
            ->orderBy('created_at')
            ->get();
    }

    #[Computed]
    public function suggestedRelationships(): Collection
    {
        $doc = $this->document;
        if (! $doc) {
            return collect();
        }

        return DocumentRelationship::with(['sourceDocument.category', 'relatedDocument.category'])
            ->where(function ($q) use ($doc): void {
                $q->where('source_document_id', $doc->id)
                    ->orWhere('related_document_id', $doc->id);
            })
            ->where('status', 'suggested')
            ->get();
    }

    public function confirmRelationship(int $relationshipId, DocumentRelationshipService $service): void
    {
        $rel = DocumentRelationship::findOrFail($relationshipId);
        $service->confirmRelationship($rel, auth()->id());
        Notification::make()->title('Relationship confirmed')->success()->send();
    }

    public function rejectRelationship(int $relationshipId, DocumentRelationshipService $service): void
    {
        $rel = DocumentRelationship::findOrFail($relationshipId);
        $service->rejectRelationship($rel, auth()->id());
        Notification::make()->title('Relationship rejected')->warning()->send();
    }
}
