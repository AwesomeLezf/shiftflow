<?php

namespace App\Leave\Requests;

use App\Models\LeaveRequest;
use App\Models\LeaveRequestAttachment;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RequestAttachments
{
    /**
     * @param  list<UploadedFile>  $files
     * @param  list<string>  $written
     */
    public function store(LeaveRequest $leave, array $files, array &$written): void
    {
        $disk = Storage::disk('local');
        $directory = 'leave-requests/'.$leave->id;

        foreach ($files as $file) {
            $storedName = (string) Str::uuid();
            $path = $directory.'/'.$storedName;
            $written[] = $path;

            if ($disk->putFileAs($directory, $file, $storedName, ['visibility' => 'private']) === false) {
                throw ValidationException::withMessages(['attachments' => __('The attachment could not be saved. Try again.')]);
            }

            $original = basename(str_replace('\\', '/', $file->getClientOriginalName()));
            $name = preg_replace('/[[:cntrl:]]/u', '', $original) ?: 'attachment';
            $leave->attachments()->create(['name' => Str::limit($name, 200, ''), 'path' => $path]);
        }
    }

    /** @param list<string> $paths */
    public function discardUnrecorded(array $paths): void
    {
        if ($paths !== []) {
            $recorded = LeaveRequestAttachment::query()->whereIn('path', $paths)->pluck('path')->all();
            Storage::disk('local')->delete(array_values(array_diff($paths, $recorded)));
        }
    }
}
