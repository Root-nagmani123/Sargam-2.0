<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CourseRepositoryDetail extends Model
{
    protected $table = 'course_repository_details'; 
    protected $primaryKey = 'pk';
    public $timestamps = false;

    protected $fillable = [
        'course_repository_master_pk',
        'course_repository_type',
        'course_master_pk',
        'subject_pk',
        'detail_document',
        'topic_pk',
        'session_date',
        'author_name',
        'sector_master_pk',
        'ministry_master_pk',
        'keyword',
        'created_date',
        'created_by',
        'modify_by',
        'modify_date',
        'status',
        'type',
        'videolink',
        'additional_videolinks',
        'video_download_enabled',
    ];

    protected $casts = [
        'session_date' => 'date',
        'created_date' => 'datetime',
        'modify_date' => 'datetime',
        'additional_videolinks' => 'array',
        // Whether the user side may download this detail's video. Viewing and
        // playing are never gated by it.
        'video_download_enabled' => 'boolean',
    ];

    /**
     * Relationship with CourseRepositoryMaster
     */
    public function master()
    {
        return $this->belongsTo(CourseRepositoryMaster::class, 'course_repository_master_pk', 'pk');
    }

    /**
     * Relationship with CourseRepositoryDocument
     */
    public function documents()
    {
        return $this->hasMany(CourseRepositoryDocument::class, 'course_repository_details_pk', 'pk');
    }

    /**
     * Relationship with User (creator)
     */
    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by', 'pk');
    }

    /**
     * Relationship with User (modifier)
     */
    public function modifier()
    {
        return $this->belongsTo(User::class, 'modify_by', 'id');
    }

    /**
     * Relationship with CourseMaster (Program/Course)
     */
    public function course()
    {
        return $this->belongsTo(CourseMaster::class, 'course_master_pk', 'pk');
    }

    /**
     * Relationship with SubjectMaster (Major Subject Name)
     */
    public function subject()
    {
        return $this->belongsTo(SubjectMaster::class, 'subject_pk', 'pk');
    }

    /**
     * Relationship with Timetable (Topic Name)
     */
    public function topic()
    {
        return $this->belongsTo(Timetable::class, 'topic_pk', 'pk');
    }

    /**
     * Relationship with FacultyMaster (Author Name - when it's a PK)
     */
    public function author()
    {
        return $this->belongsTo(FacultyMaster::class, 'author_name', 'pk');
    }

    /**
     * Relationship with SectorMaster
     */
    public function sector()
    {
        return $this->belongsTo(SectorMaster::class, 'sector_master_pk', 'pk');
    }

    /**
     * Relationship with MinistryMaster
     */
    public function ministry()
    {
        return $this->belongsTo(MinistryMaster::class, 'ministry_master_pk', 'pk');
    }

    /**
     * Scope: Get only active details
     */
    public function scopeActive($query)
    {
        return $query->where('status', 1);
    }

    /**
     * Every video of this session in display order: videolink, then the additional ones.
     *
     * @return string[]
     */
    public function getVideoLinksAttribute(): array
    {
        return self::cleanVideoLinks([$this->videolink, ...($this->additional_videolinks ?? [])]);
    }

    /**
     * Store the session's videos. The first always goes to videolink, which search and
     * the "has a video" checks read, so it is empty only when there are no videos.
     */
    public function setVideoLinks(array $links): void
    {
        $links = self::cleanVideoLinks($links);

        $this->videolink = array_shift($links);
        $this->additional_videolinks = $links ?: null;
    }

    /** @return string[] */
    private static function cleanVideoLinks(array $links): array
    {
        $links = array_map(fn ($link) => trim((string) $link), $links);

        return array_values(array_unique(array_filter($links, fn ($link) => $link !== '')));
    }

    /**
     * iframe-friendly URL for stored video links (YouTube, Vimeo, or direct URL).
     */
    public function getVideoEmbedUrlAttribute(): ?string
    {
        return self::toVideoEmbedUrl($this->videolink);
    }

    public static function toVideoEmbedUrl(?string $url): ?string
    {
        if ($url === null || trim($url) === '') {
            return null;
        }

        $url = trim($url);

        if (preg_match('#(?:youtube\.com/watch\?(?:.*&)?v=|youtu\.be/|youtube\.com/embed/)([a-zA-Z0-9_-]{11})#i', $url, $matches)) {
            return 'https://www.youtube.com/embed/' . $matches[1];
        }

        if (preg_match('#vimeo\.com/(?:video/)?(\d+)#i', $url, $matches)) {
            return 'https://player.vimeo.com/video/' . $matches[1];
        }

        return $url;
    }
}
