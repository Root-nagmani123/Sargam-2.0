<?php

namespace Omr\Models\Master;

use Illuminate\Support\Facades\Schema;

/**
 * Finds which course each examination drive belongs to, from the `examination_drives` table
 * (the table examination_drive_component_maps.examination_drive_id points to).
 * Column names are detected, so it works with the usual variants (course_master_pk, course_pk, course_id …).
 * Returns [] when the table is not in the master database.
 */
class DriveCourseLink
{
    private const TABLES = ['examination_drives', 'examination_drive', 'exam_drives'];
    private const COURSE_COLUMNS = ['course_master_pk', 'course_pk', 'course_master_id', 'course_id'];
    private const NAME_COLUMNS = ['drive_name', 'name', 'title', 'examination_name', 'exam_name'];

    /**
     * @return array<int, array{course: ?int, name: ?string, approved: bool}> keyed by drive id; approved =
     *         the Course Coordinator approved the drive (cc_status 'approved'; true when the table has no cc_status)
     */
    public static function all(): array
    {
        try {
            MasterModel::ensureConnection();
            $schema = Schema::connection(MasterModel::CONNECTION);
            foreach (self::TABLES as $table) {
                if (! $schema->hasTable($table)) {
                    continue;
                }
                $cols = $schema->getColumnListing($table);
                $id = in_array('id', $cols, true) ? 'id' : (in_array('pk', $cols, true) ? 'pk' : null);
                $course = collect(self::COURSE_COLUMNS)->first(fn ($c) => in_array($c, $cols, true));
                $name = collect(self::NAME_COLUMNS)->first(fn ($c) => in_array($c, $cols, true));
                if (! $id) {
                    return [];
                }
                $cc = in_array('cc_status', $cols, true) ? 'cc_status' : null;
                $select = array_values(array_filter([$id, $course, $name, $cc]));
                $out = [];
                foreach (\Illuminate\Support\Facades\DB::connection(MasterModel::CONNECTION)->table($table)->get($select) as $row) {
                    $out[(int) $row->{$id}] = [
                        'course' => $course && $row->{$course} !== null ? (int) $row->{$course} : null,
                        'name' => $name ? trim(html_entity_decode((string) $row->{$name}, ENT_QUOTES | ENT_HTML5, 'UTF-8')) : null,
                        'approved' => ! $cc || $row->{$cc} === 'approved',
                    ];
                }

                return $out;
            }
        } catch (\Throwable) {
            // master database unreachable or table unreadable: the form simply works without the link
        }

        return [];
    }
}
