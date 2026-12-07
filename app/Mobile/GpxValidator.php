<?php

namespace App\Mobile;

use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Http\UploadedFile;
use XMLReader;

/** Port of altaroam-gpx-storage Payload::xml() + the upload checks it ran on POST /routes/create. */
class GpxValidator
{
    public const MAX_BYTES = 8 * 1024 * 1024;

    public const MAX_POINTS = 75000;

    public static function validFile(UploadedFile $file): bool
    {
        $name = (string) $file->getClientOriginalName();
        if (! $file->isValid() || $file->getSize() < 1 || $file->getSize() > self::MAX_BYTES
            || mb_strlen($name) > 200 || preg_match('#[/\\\\\x00-\x1f]|\.\.#', $name) || ! preg_match('/^[^.].*\.gpx$/i', $name)) {
            return false;
        }

        return self::validXml((string) file_get_contents($file->getRealPath()));
    }

    public static function validXml(string $body): bool
    {
        if ($body === '' || strlen($body) > self::MAX_BYTES || str_contains($body, "\0")
            || preg_match('//u', $body) !== 1 || preg_match('/<!DOCTYPE|<!ENTITY/i', $body)) {
            return false;
        }
        $previous = libxml_use_internal_errors(true);
        try {
            $reader = new XMLReader;
            if (! $reader->XML($body, null, LIBXML_NONET)) {
                return false;
            }
            $nodes = $points = 0;
            try {
                while (@$reader->read()) {
                    if (++$nodes > 250000 || $reader->depth > 64 || $reader->nodeType === XMLReader::DOC_TYPE
                        || ($reader->nodeType === XMLReader::ELEMENT && in_array($reader->localName, ['trkpt', 'rtept'], true) && ++$points > self::MAX_POINTS)) {
                        return false;
                    }
                }
            } finally {
                $reader->close();
            }
            $doc = new DOMDocument;
            $doc->resolveExternals = false;
            $doc->substituteEntities = false;
            if (! @$doc->loadXML($body, LIBXML_NONET) || $doc->doctype !== null) {
                return false;
            }
            $root = $doc->documentElement;
            $ns = $root?->namespaceURI ?? '';
            if (! $root || $root->localName !== 'gpx'
                || ! in_array($ns, ['http://www.topografix.com/GPX/1/0', 'http://www.topografix.com/GPX/1/1'], true)
                || $root->getAttribute('version') !== ($ns === 'http://www.topografix.com/GPX/1/0' ? '1.0' : '1.1')
                || trim($root->getAttribute('creator')) === '') {
                return false;
            }
            $xp = new DOMXPath($doc);
            $xp->registerNamespace('g', $ns);
            $groups = $xp->query('/g:gpx/g:trk/g:trkseg | /g:gpx/g:rte');
            if (! $groups || $groups->length === 0) {
                return false;
            }
            foreach ($groups as $group) {
                $distinct = [];
                foreach ($group->childNodes as $point) {
                    if (! $point instanceof DOMElement || $point->namespaceURI !== $ns
                        || $point->localName !== ($group->localName === 'rte' ? 'rtept' : 'trkpt')) {
                        continue;
                    }
                    foreach (['lat' => 90, 'lon' => 180] as $attribute => $limit) {
                        $value = $point->getAttribute($attribute);
                        if (! preg_match('/^[+-]?(?:\d+(?:\.\d*)?|\.\d+)$/D', $value) || abs((float) $value) > $limit) {
                            return false;
                        }
                    }
                    $distinct[(float) $point->getAttribute('lat').','.(float) $point->getAttribute('lon')] = true;
                }
                if (count($distinct) < 2) {
                    return false;
                }
            }

            return true;
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }
    }

    /** Min/max <ele> of the track, for the route_gpx_files row. */
    public static function elevationRange(string $body): array
    {
        preg_match_all('#<ele>\s*(-?\d+(?:\.\d+)?)\s*</ele>#i', $body, $m);
        $values = array_map('floatval', $m[1] ?? []);

        return $values ? [(int) round(min($values)), (int) round(max($values))] : [null, null];
    }
}
