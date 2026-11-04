<?php

namespace App\Exports;

/** Finds the exporter for a format word. Knows nothing about CSV or Excel itself. */
class ExportRegistry
{
    /** @param iterable<ReportExporter> $exporters */
    public function __construct(private iterable $exporters) {}

    public function for(string $format): ReportExporter
    {
        foreach ($this->exporters as $exporter) {
            if ($exporter->format() === strtolower($format)) {
                return $exporter;
            }
        }

        abort(404, 'Unknown export format.');
    }
}
