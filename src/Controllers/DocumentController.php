<?php
declare(strict_types=1);

namespace Energietracker\Controllers;

use Energietracker\Http\Request;
use Energietracker\Http\Response;
use Energietracker\Services\DocumentArchive;

/**
 * v3.15.0 (#124) — Ansicht „Dokumente“: alle Dokumente mit ihren Stellen, Name ändern, an weitere Stellen hängen oder
 * dort lösen. Hochladen, Öffnen und Löschen bleiben bei Posteingang und Belegen.
 */
final class DocumentController
{
    public function __construct(private DocumentArchive $archive) {}

    /** `?count=1` — nur die Zahl (Menüpunkt bei ausgeblendetem Posteingang). */
    public function index(Request $req): never
    {
        if ($req->flag('count')) Response::json(['count' => $this->archive->count()]);
        Response::json(['documents' => $this->archive->list(), 'targets' => $this->archive->targets()]);
    }

    public function update(Request $req): never
    {
        Response::json($this->archive->rename((string)$req->param('id'), $req->input('label')));
    }

    public function attach(Request $req): never
    {
        Response::json($this->archive->attach(...$this->link($req)));
    }

    public function detach(Request $req): never
    {
        Response::json($this->archive->detach(...$this->link($req)));
    }

    /** @return array{0:string,1:string,2:string,3:string} */
    private function link(Request $req): array
    {
        return array_map('strval', [$req->param('id'), $req->param('type'), $req->param('utility'), $req->param('target')]);
    }
}
