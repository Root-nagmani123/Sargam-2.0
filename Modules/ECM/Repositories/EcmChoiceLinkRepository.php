<?php

namespace Modules\ECM\Repositories;

use App\Models\CourseMaster;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\ECM\Entities\EcmChoiceLink;

/**
 * All database (and icon file) access for ECM choice links (ecm_choice_links).
 */
class EcmChoiceLinkRepository
{
    private const ACTIVE = 1;

    public function listQuery(): Builder
    {
        return EcmChoiceLink::query()
            ->leftJoin('course_group_type_master as t', 't.pk', '=', 'ecm_choice_links.group_type_pk')
            ->leftJoin('course_master as c', 'c.pk', '=', 'ecm_choice_links.course_pk')
            ->select([
                'ecm_choice_links.id',
                'ecm_choice_links.name',
                'ecm_choice_links.slug',
                'ecm_choice_links.group_type_pk',
                'ecm_choice_links.course_pk',
                'ecm_choice_links.alert_title',
                'ecm_choice_links.title',
                'ecm_choice_links.subtitle',
                'ecm_choice_links.icon',
                'ecm_choice_links.can_update',
                'ecm_choice_links.selection_mode',
                'ecm_choice_links.allow_repeat',
                'ecm_choice_links.status',
                'ecm_choice_links.created_at',
                't.type_name',
                'c.course_name',
            ]);
    }

    /** Active group types for the dropdown: [pk => type_name]. */
    public function groupTypeOptions(): Collection
    {
        return DB::table('course_group_type_master')
            ->where('active_inactive', self::ACTIVE)
            ->orderBy('type_name')
            ->pluck('type_name', 'pk');
    }

    /** The module's courses for the dropdown (Activity Courses page): [pk => course_name]. */
    public function courseOptions(): Collection
    {
        return app(EcmCourseRepository::class)->options();
    }

    /** True when another link (not $ignoreId) already has this slug; case is ignored, as the unique index does. */
    public function slugTaken(string $slug, ?int $ignoreId = null): bool
    {
        return EcmChoiceLink::query()
            ->whereRaw('LOWER(slug) = ?', [mb_strtolower(trim($slug))])
            ->when($ignoreId, fn ($q, $id) => $q->whereKeyNot($id))
            ->exists();
    }

    public function create(array $data, ?UploadedFile $icon): EcmChoiceLink
    {
        if ($icon) {
            $data['icon'] = $icon->store(EcmChoiceLink::ICON_DIR, 'public');
        }

        try {
            return EcmChoiceLink::create($data);
        } catch (\Throwable $e) {
            // Not saved (e.g. the slug was taken meanwhile): don't leave the upload behind.
            if (! empty($data['icon'])) {
                Storage::disk('public')->delete($data['icon']);
            }
            throw $e;
        }
    }

    /** $removeIcon drops the current icon (back to the default) when no new one is uploaded. */
    public function update(EcmChoiceLink $link, array $data, ?UploadedFile $icon, bool $removeIcon = false): EcmChoiceLink
    {
        $oldIcon = $link->icon;

        if ($icon) {
            $data['icon'] = $icon->store(EcmChoiceLink::ICON_DIR, 'public');
        } elseif ($removeIcon) {
            $data['icon'] = null;
        }

        try {
            $link->update($data);
        } catch (\Throwable $e) {
            // Not saved: drop the new upload, keep the old icon.
            if ($icon && ! empty($data['icon'])) {
                Storage::disk('public')->delete($data['icon']);
            }
            throw $e;
        }

        if ($oldIcon && $oldIcon !== $link->icon) {
            Storage::disk('public')->delete($oldIcon);
        }

        return $link;
    }
}
