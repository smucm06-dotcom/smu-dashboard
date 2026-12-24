<?php

namespace Tests\Concerns;

use App\Models\DepartmentResponseImage;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

// Evidence for Submit response tests: a small real PDF as a department attaches it, and a photo saved the way replies
// were sent before PDFs replaced photos (those stay with their reply, shown and linked as before).
trait EvidencePdfs
{
    protected function pdf(string $name = 'evidence.pdf'): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, $this->pdfContent($name));
    }

    // The bytes of pdf($name): a minimal PDF, different for each name.
    protected function pdfContent(string $name): string
    {
        return "%PDF-1.4\n% ".$name."\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n";
    }

    // A photo kept with a reply (or a report, by its key) as the form saved them before evidence became PDFs.
    protected function oldPhoto(int $initiativeId, string $table, int $responseId, ?string $reportKey = null, int $position = 1): DepartmentResponseImage
    {
        $path = DepartmentResponseImage::FOLDER.'/'.$initiativeId.'/old-'.$position.'-'.$responseId.'.png';
        Storage::disk('local')->put($path, base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg=='));

        return DepartmentResponseImage::create(array_filter([
            'initiative_id' => $initiativeId,
            'response_table' => $table,
            'response_id' => $responseId,
            'report_key' => $reportKey,
            'stored_path' => $path,
            'original_name' => 'old-photo.png',
            'size' => Storage::disk('local')->size($path),
            'position' => $position,
        ], fn ($value) => $value !== null));
    }
}
