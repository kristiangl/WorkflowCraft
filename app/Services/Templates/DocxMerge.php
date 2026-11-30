<?php

namespace App\Services\Templates;

use DateTimeInterface;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use InvalidArgumentException;
use ZipArchive;

/**
 * Fills a Word (.docx) template's merge fields, the way WorkflowMax, Word mail merge and similar tools do:
 *
 * - «FieldName» merge fields, in both the simple and the complex form Word writes.
 * - Switches: \b "text before" and \f "text after" (only when the value is not empty), and \@ "date format".
 * - Repeating regions: everything from «TableStart:Name» to «TableEnd:Name» repeats once per row of the
 *   Name table. Inside a Word table the whole rows repeat; elsewhere the whole paragraphs repeat.
 *
 * Fields that are not recognised merge as empty text and are reported, so a template can be checked.
 */
class DocxMerge
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const MARK = 'urn:workflowcraft:merge';

    /** @var list<string> */
    private array $unknown = [];

    /**
     * @param  array<string, string|DateTimeInterface|null>  $fields
     * @param  array<string, list<array<string, string|DateTimeInterface|null>>>  $tables
     * @return list<string> field names the template uses that have no value source
     */
    public function render(string $template, array $fields, array $tables, string $output): array
    {
        if (! copy($template, $output)) {
            throw new InvalidArgumentException('The template could not be copied.');
        }
        $zip = new ZipArchive;
        if ($zip->open($output) !== true) {
            throw new InvalidArgumentException('The template is not a valid Word document.');
        }
        $this->unknown = [];
        try {
            foreach ($this->parts($zip) as $part) {
                $zip->addFromString($part, $this->mergePart((string) $zip->getFromName($part), $fields, $tables));
            }
        } finally {
            $zip->close();
        }

        return array_values(array_unique($this->unknown));
    }

    /**
     * The merge fields and regions a template uses, for checking it before saving.
     *
     * @return array{fields: list<string>, regions: list<string>}
     */
    public function inspect(string $template): array
    {
        $zip = new ZipArchive;
        if ($zip->open($template, ZipArchive::RDONLY) !== true || $zip->locateName('word/document.xml') === false) {
            throw new InvalidArgumentException('Upload a Word document (.docx).');
        }
        $fields = $regions = [];
        try {
            foreach ($this->parts($zip) as $part) {
                [$dom] = $this->load((string) $zip->getFromName($part));
                foreach ($this->markers($dom) as $marker) {
                    $name = $marker->getAttribute('name');
                    if (str_starts_with($name, 'TableStart:')) {
                        $regions[] = substr($name, 11);
                    } elseif (! str_starts_with($name, 'TableEnd:')) {
                        $fields[] = $name;
                    }
                }
            }
        } finally {
            $zip->close();
        }

        return ['fields' => array_values(array_unique($fields)), 'regions' => array_values(array_unique($regions))];
    }

    /** @return list<string> */
    private function parts(ZipArchive $zip): array
    {
        $parts = [];
        for ($index = 0; $index < $zip->numFiles; $index++) {
            $name = (string) $zip->getNameIndex($index);
            if (preg_match('~^word/(document|header\d*|footer\d*)\.xml$~D', $name)) {
                $parts[] = $name;
            }
        }

        return $parts;
    }

    private function mergePart(string $xml, array $fields, array $tables): string
    {
        [$dom, $xpath] = $this->load($xml);

        // Repeating regions first, so their rows merge with the row's values.
        while ($start = $this->firstRegionStart($dom)) {
            $name = substr($start->getAttribute('name'), 11);
            $end = null;
            foreach ($this->markers($dom) as $marker) {
                if ($marker->getAttribute('name') === 'TableEnd:'.$name && $this->follows($start, $marker)) {
                    $end = $marker;
                    break;
                }
            }
            if (! $end) {
                $start->parentNode->removeChild($start);
                continue;
            }
            $this->repeat($xpath, $start, $end, $tables[$name] ?? [], $fields, $name);
        }

        foreach ($this->markers($dom) as $marker) {
            $name = $marker->getAttribute('name');
            if (str_starts_with($name, 'TableEnd:')) {
                $marker->parentNode->removeChild($marker);
                continue;
            }
            $this->fill($marker, $fields, $name);
        }

        // Copied rows can keep a declaration of the marker namespace even though no marker remains.
        return (string) preg_replace('/\s+xmlns:[A-Za-z0-9]+="'.preg_quote(self::MARK, '/').'"/', '', $dom->saveXML());
    }

    /** @return array{0: DOMDocument, 1: DOMXPath} */
    private function load(string $xml): array
    {
        $dom = new DOMDocument;
        $dom->preserveWhiteSpace = true;
        if (! @$dom->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT)) {
            throw new InvalidArgumentException('The Word document could not be read.');
        }
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);
        $this->markComplexFields($xpath);
        $this->markSimpleFields($xpath);

        return [$dom, $xpath];
    }

    /** Replace each complex MERGEFIELD (begin … instrText … separate … result … end) with one marker. */
    private function markComplexFields(DOMXPath $xpath): void
    {
        foreach (iterator_to_array($xpath->query('//w:r[w:fldChar[@w:fldCharType="begin"]]')) as $begin) {
            if (! $begin->parentNode) {
                continue;
            }
            $nodes = [$begin];
            $instruction = '';
            $depth = 1;
            $separated = false;
            $format = null;
            for ($node = $begin->nextSibling; $node && $depth > 0; $node = $node->nextSibling) {
                $nodes[] = $node;
                if (! $node instanceof DOMElement || $node->localName !== 'r') {
                    continue;
                }
                $char = $xpath->query('w:fldChar', $node)->item(0);
                $type = $char instanceof DOMElement ? $char->getAttributeNS(self::W, 'fldCharType') : null;
                if ($type === 'begin') {
                    $depth++;
                } elseif ($type === 'end') {
                    $depth--;
                } elseif ($type === 'separate' && $depth === 1) {
                    $separated = true;
                } elseif ($depth === 1 && ! $separated) {
                    foreach ($xpath->query('w:instrText', $node) as $text) {
                        $instruction .= $text->textContent;
                    }
                } elseif ($depth === 1 && $separated && ! $format && $xpath->query('w:t', $node)->length) {
                    $format = $xpath->query('w:rPr', $node)->item(0);
                }
            }
            if ($depth !== 0 || ! preg_match('/^\s*MERGEFIELD\s/i', $instruction)) {
                continue;
            }
            $marker = $this->marker($begin->ownerDocument, $instruction, $format ?? $xpath->query('w:rPr', $begin)->item(0));
            $begin->parentNode->insertBefore($marker, $begin);
            foreach ($nodes as $node) {
                $node->parentNode?->removeChild($node);
            }
        }
    }

    private function markSimpleFields(DOMXPath $xpath): void
    {
        foreach (iterator_to_array($xpath->query('//w:fldSimple')) as $field) {
            $instruction = $field->getAttributeNS(self::W, 'instr');
            if (! preg_match('/^\s*MERGEFIELD\s/i', $instruction)) {
                continue;
            }
            $marker = $this->marker($field->ownerDocument, $instruction, $xpath->query('.//w:rPr', $field)->item(0));
            $field->parentNode->replaceChild($marker, $field);
        }
    }

    private function marker(DOMDocument $dom, string $instruction, ?DOMNode $format): DOMElement
    {
        [$name, $switches] = $this->parse($instruction);
        $marker = $dom->createElementNS(self::MARK, 'wcmerge:field');
        $marker->setAttribute('name', $name);
        $marker->setAttribute('switches', json_encode($switches));
        if ($format) {
            $marker->appendChild($format->cloneNode(true));
        }

        return $marker;
    }

    /** @return array{0: string, 1: array<string, string>} */
    private function parse(string $instruction): array
    {
        $rest = trim((string) preg_replace('/^\s*MERGEFIELD\s+/i', '', $instruction));
        if (preg_match('/^"([^"]*)"\s*(.*)$/s', $rest, $match) || preg_match('/^(\S+)\s*(.*)$/s', $rest, $match)) {
            [, $name, $rest] = $match;
        } else {
            $name = $rest;
            $rest = '';
        }
        $switches = [];
        preg_match_all('/\\\\([bf@#*])\s*(?:"([^"]*)"|(\S+))?/', $rest, $found, PREG_SET_ORDER);
        foreach ($found as $switch) {
            $switches[$switch[1]] = ($switch[2] ?? '') !== '' ? $switch[2] : ($switch[3] ?? '');
        }

        return [trim($name), $switches];
    }

    /** @return list<DOMElement> */
    private function markers(DOMDocument $dom): array
    {
        return iterator_to_array($dom->getElementsByTagNameNS(self::MARK, 'field'));
    }

    private function firstRegionStart(DOMDocument $dom): ?DOMElement
    {
        foreach ($this->markers($dom) as $marker) {
            if (str_starts_with($marker->getAttribute('name'), 'TableStart:')) {
                return $marker;
            }
        }

        return null;
    }

    private function follows(DOMNode $first, DOMNode $second): bool
    {
        // DOMNode has no compareDocumentPosition in PHP; walk the document instead.
        $seen = false;
        $walker = function (DOMNode $node) use (&$walker, $first, $second, &$seen): ?bool {
            if ($node->isSameNode($first)) {
                $seen = true;
            } elseif ($node->isSameNode($second)) {
                return $seen;
            }
            foreach ($node->childNodes ?? [] as $child) {
                if (($result = $walker($child)) !== null) {
                    return $result;
                }
            }

            return null;
        };

        return (bool) $walker($first->ownerDocument->documentElement);
    }

    private function repeat(DOMXPath $xpath, DOMElement $start, DOMElement $end, array $rows, array $fields, string $name): void
    {
        $startRow = $this->ancestor($start, 'tr');
        $endRow = $this->ancestor($end, 'tr');
        if ($startRow && $endRow && $startRow->parentNode->isSameNode($endRow->parentNode)) {
            [$first, $last] = [$startRow, $endRow];
        } else {
            [$first, $last] = [$this->ancestor($start, 'p'), $this->ancestor($end, 'p')];
            if (! $first || ! $last || ! $first->parentNode->isSameNode($last->parentNode)) {
                // Not a usable region: drop the markers and leave the content.
                $start->parentNode->removeChild($start);
                $end->parentNode->removeChild($end);

                return;
            }
        }
        $start->parentNode->removeChild($start);
        $end->parentNode->removeChild($end);

        $template = [];
        for ($node = $first; $node; $node = $node->nextSibling) {
            $template[] = $node;
            if ($node->isSameNode($last)) {
                break;
            }
        }
        $parent = $first->parentNode;
        foreach ($rows as $row) {
            foreach ($template as $node) {
                $copy = $node->cloneNode(true);
                $parent->insertBefore($copy, $first);
                if ($copy instanceof DOMElement) {
                    foreach (iterator_to_array($copy->getElementsByTagNameNS(self::MARK, 'field')) as $marker) {
                        $field = $marker->getAttribute('name');
                        if (str_starts_with($field, 'TableStart:') || str_starts_with($field, 'TableEnd:')) {
                            continue;
                        }
                        $this->fill($marker, array_key_exists($field, $row) ? $row : $fields, $field, $name);
                    }
                }
            }
        }
        foreach ($template as $node) {
            $parent->removeChild($node);
        }
    }

    private function ancestor(DOMNode $node, string $name): ?DOMElement
    {
        for ($current = $node->parentNode; $current; $current = $current->parentNode) {
            if ($current instanceof DOMElement && $current->namespaceURI === self::W && $current->localName === $name) {
                return $current;
            }
        }

        return null;
    }

    private function fill(DOMElement $marker, array $values, string $name, ?string $region = null): void
    {
        if (! array_key_exists($name, $values)) {
            $this->unknown[] = $region ? "{$region}: {$name}" : $name;
        }
        $switches = json_decode($marker->getAttribute('switches'), true) ?: [];
        $value = $this->format($values[$name] ?? null, $switches);
        if ($value !== '') {
            $value = ($switches['b'] ?? '').$value.($switches['f'] ?? '');
        }

        $dom = $marker->ownerDocument;
        $format = null;
        foreach ($marker->childNodes as $child) {
            $format = $child;
        }
        $insert = $marker;
        $lines = preg_split('/\R/u', $value) ?: [''];
        $run = $dom->createElementNS(self::W, 'w:r');
        if ($format) {
            $run->appendChild($format->cloneNode(true));
        }
        foreach ($lines as $index => $line) {
            if ($index > 0) {
                $run->appendChild($dom->createElementNS(self::W, 'w:br'));
            }
            $text = $dom->createElementNS(self::W, 'w:t');
            $text->setAttribute('xml:space', 'preserve');
            $text->appendChild($dom->createTextNode($line));
            $run->appendChild($text);
        }
        $insert->parentNode->replaceChild($run, $marker);
    }

    private function format(mixed $value, array $switches): string
    {
        if ($value instanceof DateTimeInterface) {
            return $value->format(isset($switches['@']) && $switches['@'] !== '' ? $this->dateFormat($switches['@']) : 'j F Y');
        }

        return (string) ($value ?? '');
    }

    /** Convert a Word date picture such as "d MMMM yyyy" to a PHP date format. */
    private function dateFormat(string $picture): string
    {
        $map = ['dddd' => 'l', 'ddd' => 'D', 'dd' => 'd', 'd' => 'j', 'MMMM' => 'F', 'MMM' => 'M', 'MM' => 'm', 'M' => 'n',
            'yyyy' => 'Y', 'yy' => 'y', 'HH' => 'H', 'H' => 'G', 'hh' => 'h', 'h' => 'g', 'mm' => 'i', 'ss' => 's', 'AM/PM' => 'A', 'am/pm' => 'a'];
        $format = '';
        while ($picture !== '') {
            foreach ($map as $token => $php) {
                if (str_starts_with($picture, $token)) {
                    $format .= $php;
                    $picture = substr($picture, strlen($token));

                    continue 2;
                }
            }
            $format .= ctype_alpha($picture[0]) ? '\\'.$picture[0] : $picture[0];
            $picture = substr($picture, 1);
        }

        return $format;
    }
}
