<?php
declare(strict_types=1);

namespace Energietracker\Support;

/**
 * v3.14.0 — Ein Parameter einer Meldung, der selbst ein Katalogtext ist: I18nService::t() übersetzt ihn in derselben
 * Sprache wie den Satz, in den er gehört. So nennt `errors.common.tooLong` ein Feld mit seiner Bezeichnung aus dem
 * Formular in der Sprache der Anfrage („„Notiz“ ist zu lang …“), ohne dass der Dienst die Sprache kennt.
 *
 * Kein skalarer Wert: Die maschinenlesbaren Angaben eines Fehlers (ErrorHandler::fieldDetail, `detail`) nehmen nur
 * Skalare, `detail.field` bleibt der technische Schlüssel. Ohne Übersetzer (Log, JSON) steht der Schlüssel da.
 */
final class CatalogText implements \JsonSerializable
{
    /** @param array<string,scalar|CatalogText> $params */
    public function __construct(
        public readonly string $key,
        public readonly array $params = [],
    ) {
    }

    public function __toString(): string
    {
        return $this->key;
    }

    public function jsonSerialize(): string
    {
        return $this->key;
    }
}
