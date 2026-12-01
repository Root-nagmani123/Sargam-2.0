<?php

namespace Omr\Models\Master;

use Illuminate\Database\Eloquent\Model;

/**
 * Read-only models for the LBSNAA master tables (course, subject, component, drive components).
 * Inside Sargam these are Sargam's own tables, read on Sargam's default connection
 * (the standalone app opened a second connection to another database here).
 */
abstract class MasterModel extends Model
{
    /** null = Sargam's default connection. */
    public const CONNECTION = null;

    public $timestamps = false;

    protected $guarded = ['*'];

    /** Nothing to set up: the master tables are in Sargam's own database. */
    public static function ensureConnection(): void
    {
    }

    /** Names in the master tables sometimes contain HTML entities such as "&amp;". */
    protected static function clean(?string $v): string
    {
        return trim(html_entity_decode((string) $v, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    /** True when the master database can be reached (the exam form still works without it). */
    public static function available(): bool
    {
        try {
            self::ensureConnection();
            $schema = \Illuminate\Support\Facades\Schema::connection(self::CONNECTION);
            foreach (['course_master', 'subject_master', 'component_master', 'examination_drive_component_maps'] as $t) {
                if (! $schema->hasTable($t)) {
                    return false;
                }
            }

            return true;
        } catch (\Throwable) {
            return false;
        }
    }
}
