<?php

use Illuminate\Http\UploadedFile;

/** A strict-valid GPX 1.1 track heading south-west from ($lat, $lon). */
function tn_gpx(float $lat = 37.60, float $lon = 22.20, int $points = 30, ?string $name = null): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8"?><gpx version="1.1" creator="AltaRoam test" xmlns="http://www.topografix.com/GPX/1/1"><trk>'.($name ? "<name>{$name}</name>" : '').'<trkseg>';
    for ($i = 0; $i < $points; $i++) {
        $xml .= '<trkpt lat="'.round($lat - $i * 0.0006, 6).'" lon="'.round($lon - $i * 0.0005, 6).'"><ele>'.(900 + $i * 9).'</ele></trkpt>';
    }

    return $xml.'</trkseg></trk></gpx>';
}

function tn_upload(string $name, string $body): UploadedFile
{
    return UploadedFile::fake()->createWithContent($name, $body);
}

/** @param  array<string, string>  $entries */
function tn_zip(string $name, array $entries): UploadedFile
{
    $path = tempnam(sys_get_temp_dir(), 'tnzip');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    foreach ($entries as $entry => $body) {
        $zip->addFromString($entry, $body);
    }
    $zip->close();

    return new UploadedFile($path, $name, 'application/zip', null, true);
}
