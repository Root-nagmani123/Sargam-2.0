<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\CourseRepositoryMaster;
use App\Models\CourseRepositoryDetail;
use App\Models\CourseRepositoryDocument;
use App\Models\CourseRepositorySubtopic;
use App\Models\CourseMaster;
use App\Models\SubjectMaster;
use App\Models\FacultyMaster; 
use App\Models\SectorMaster;
use App\Models\MinistryMaster;
use App\Models\Timetable;
use App\Rules\SafeUploadedDocument;
use App\Support\CourseRepositorySearch;
use App\Support\DataTableSearchHelper;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Exception;


class CourseRepositoryController extends Controller
{
    /** The sidebar permission of the Central Course Repository admin screen. */
    public const ADMIN_PERMISSION = 'course_repository';

    /** Most videos one session may carry. */
    private const MAX_VIDEOS = 20;

    /**
     * These links are rendered as href and iframe src, so no scheme but http(s) is let
     * in. Scheme-less values pass: imported rows hold them and must stay editable.
     */
    private const VIDEO_LINK_RULES = ['nullable', 'string', 'max:2000', 'regex:/\A(https?:\/\/.*|[^:]*)\z/i'];

    /** Files stored by the current request, removed again if its edit is rolled back. */
    private array $storedPaths = [];

    public function __construct()
    {
        // Every repository write — folders and documents — was open to any login,
        // officer trainees included (PR #334 F-041). Gated on the same rule the
        // sidebar uses for the admin screen that offers these actions, so the route
        // and the menu agree; the read-only user screens are unaffected.
        $this->middleware(function ($request, $next) {
            if (! canUseStaffMenu(self::ADMIN_PERMISSION)) {
                abort(403);
            }

            return $next($request);
        })->only(['store', 'update', 'destroy', 'uploadDocument', 'updateDocument', 'deleteDocument']);
    }

    /** The folders this page lists at its root: not deleted, no parent. */
    private function rootRepositoriesQuery()
    {
        return CourseRepositoryMaster::where('del_folder_status', 1)
            ->where(function ($query) {
                $query->whereNull('parent_type')
                    ->orWhere('parent_type', 0);
            });
    }

    /** "Course Repository Folders" dashboard card: the folders index() lists at its root. */
    public function dashboardRootFolderCount(): int
    {
        return $this->rootRepositoriesQuery()->count();
    }

    /**
     * Display listing of all course repositories
     * GET /course-repository
     * Optional parent_pk query parameter to show children of a specific parent
     */
    public function index(Request $request)
    {
        try {
            $parentPk = $request->query('parent_pk');
            $parentRepository = null;
            $ancestors = [];
            $documents_count_array = [];

            if ($parentPk) {
                // Show children of specific parent
                $parentRepository = CourseRepositoryMaster::findOrFail($parentPk);
                $repositories = $parentRepository->children()
                    ->with(['children', 'documents'])
                    ->orderBy('created_date', 'desc')
                    ->get();
                   
            
                                $documents_count_array = [];

                    foreach ($repositories as $child) {

                        $documents_count = CourseRepositoryDetail::where(
                            'course_repository_master_pk',
                            $child->pk
                        )->count();

                        $documents_count_array[$child->pk] = $documents_count;
                    }


                // Build ancestor chain for breadcrumb
                $current = $parentRepository;
                while ($current && $current->parent) {
                    // Prepend to keep order from root -> ... -> parent
                    array_unshift($ancestors, $current->parent);
                    $current = $current->parent;
                }
            } else {
                // Show only root repositories (no parent or parent_type = 0)
                $repositories = $this->rootRepositoriesQuery()
                    ->with(['children', 'documents'])
                    ->orderBy('created_date', 'desc')
                    ->get();
                    $documents_count_array = [];

                    foreach ($repositories as $child) {

                        $documents_count = CourseRepositoryDetail::where(
                            'course_repository_master_pk',
                            $child->pk
                        )->count();

                        $documents_count_array[$child->pk] = $documents_count;
                    }
                    
            }
            
            return view('admin.course-repository.index', [
                'repositories' => $repositories,
                'parentRepository' => $parentRepository,
                'parentPk' => $parentPk,
                'ancestors' => $ancestors,
                'documents_count_array' => $documents_count_array,
            ]);
        } catch (Exception $e) {
            Log::error('Error in course repository index: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load repositories');
        }
    }

    /**
     * Show repository details
     * GET /course-repository/{pk}
     */
    public function show($pk)
    {
        try {
            $repository = CourseRepositoryMaster::with([
                'details' => function($query) {
                    $query->with(['documents', 'course', 'subject', 'topic', 'creator']);
                }, 
                'parent',
                'children' => function($query) {
                    $query->with(['documents', 'children' => function($q) {
                        $q->with(['documents', 'children' => function($q2) {
                            $q2->with('documents');
                        }]);
                    }]);
                },
                'documents'
            ])->findOrFail($pk);
            $documents_count_array = [];
            
            foreach ($repository->children as $child) {
                        $documents_count = CourseRepositoryDetail::where(
                            'course_repository_master_pk',
                            $child->pk
                        )->count();
                        $documents_count_array[$child->pk] = $documents_count;
                         }
          
            
            // Get all documents linked through details with course_repository_details_pk
            // Also include documents directly linked to master via course_repository_master_pk
            $documents = CourseRepositoryDocument::where('del_type', 1)
                ->where(function($query) use ($pk) {
                    $query->where('course_repository_master_pk', $pk)
                        ->orWhereIn('course_repository_details_pk',
                            CourseRepositoryDetail::where('course_repository_master_pk', $pk)->pluck('pk')
                        );
                })
                ->with(['detail.course', 'detail.subject', 'detail.topic', 'detail.author', 'detail.sector', 'detail.ministry'])
                ->orderBy('pk', 'desc')
                ->get();

            // Legacy imported rows store subject/topic/author foreign keys from the
            // source system rather than local master pks, so the relations above
            // resolve to null. The keyword column was populated at import time as
            // "batch,subject,topic,date,author" — fall back to it, and finally to
            // the raw id, when the relation doesn't resolve.
            $documents->each(function (CourseRepositoryDocument $doc) {
                $detail = $doc->detail;
                if (!$detail) {
                    return;
                }
                $keywordParts = array_map('trim', explode(',', (string) $detail->keyword));
                // course_master_pk itself is sometimes a meaningless numeric id from the
                // source system rather than a name — prefer the keyword's batch segment
                // (index 0) when present, same as the other fields below, before falling
                // back to that raw id.
                $doc->fallback_course = $detail->course?->course_name ?: ($keywordParts[0] ?? null) ?: $detail->course_master_pk;
                $doc->fallback_subject = $detail->subject?->subject_name ?: ($keywordParts[1] ?? null) ?: $detail->subject_pk;
                $doc->fallback_topic = $detail->topic?->subject_topic ?: ($keywordParts[2] ?? null) ?: $detail->topic_pk;
                $doc->fallback_author = $detail->author?->full_name ?: ($keywordParts[4] ?? null) ?: $detail->author_name;
            });

            // Build ancestor chain for breadcrumb
            $ancestors = [];
            $current = $repository;
            while ($current && $current->parent) {
                array_unshift($ancestors, $current->parent);
                $current = $current->parent;
            }
           
            return view('admin.course-repository.show', [
                'repository' => $repository,
                'documents' => $documents,
                'ancestors' => $ancestors,
                'documents_count_array' => $documents_count_array,
                // Data for dynamic dropdowns
                // Active = still running, i.e. enabled AND not yet ended — the same
                // definition the rest of the app uses (CourseAttendanceNoticeMapController,
                // MemoDisciplineController). Archived is deliberately "everything else"
                // rather than active_inactive=0, so every course lands in exactly one
                // bucket and none becomes unreachable.
                //
                // This used to split on active_inactive alone, which is an enabled/disabled
                // flag, not a lifecycle one: nearly every course is enabled, so "Active"
                // listed 141 of 143 courses — i.e. the filter appeared to do nothing.
                'activeCourses' => CourseMaster::activeRunning()->orderBy('pk')->get(),
                'archivedCourses' => CourseMaster::archived()->orderBy('pk')->get(),
                'subjects' => SubjectMaster::where('active_inactive', 1)->get(),
                'topics' => CourseRepositorySubtopic::all(),
                'authors' => FacultyMaster::select('pk','full_name')->get(),
                'sectors' => SectorMaster::active()->get(),
                'ministries' => MinistryMaster::active()->get(),
            ]);
        } catch (Exception $e) {
            Log::error('Error in course repository show: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Repository not found');
        }
    }

    /**
     * Show create repository form
     * GET /course-repository/create
     * Optional parent_pk query parameter for creating child repositories
     */
    public function create(Request $request)
    {
        try {
            $subtopics = CourseRepositorySubtopic::all();
            $parentPk = $request->query('parent_pk');
            $parentRepository = null;
            
            if ($parentPk) {
                $parentRepository = CourseRepositoryMaster::findOrFail($parentPk);
            }
            
            return view('admin.course-repository.create', [
                'subtopics' => $subtopics,
                'parentRepository' => $parentRepository,
                'parentPk' => $parentPk,
            ]);
        } catch (Exception $e) {
            Log::error('Error loading create form: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load form');
        }
    }

    /**
     * Store a new repository
     * POST /course-repository
     */
    public function store(Request $request)
    {
        try {
            $validated = $request->validate([
                'course_repository_name' => 'required|string|max:500',
                'folder_type' => 'nullable|integer',
                'parent_type' => 'nullable|integer',
                'file_type' => 'nullable|integer',
                'full_path' => 'nullable|string|max:255',
                'course_repository_details' => 'nullable|string|max:1000',
                'category_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'category_attachment' => 'nullable|file|mimes:jpeg,png,jpg,gif,pdf,doc,docx,xls,xlsx|max:5120',
            ]);

            $validated['created_date'] = now();
            $validated['created_by'] = auth()->id();
            $validated['status'] = 1;
            $validated['del_folder_status'] = 1;
            
            // If parent_type not provided or empty, set to null (root repository)
            if (!isset($validated['parent_type']) || empty($validated['parent_type'])) {
                $validated['parent_type'] = null;
            }
            
            // Handle image upload
            if ($request->hasFile('category_image')) {
                $image = $request->file('category_image');
                $imageName = time() . '_' . uniqid() . '.' . safe_upload_extension($image);
                $image->storeAs('course-repository/categories', $imageName, 'public');
                $validated['category_image'] = 'course-repository/categories/' . $imageName;
            }

            // Handle attachment upload
            if ($request->hasFile('category_attachment')) {
                $attachment = $request->file('category_attachment');
                $attachmentName = time() . '_' . uniqid() . '.' . safe_upload_extension($attachment);
                $attachment->storeAs('course-repository/attachments', $attachmentName, 'public');
                $validated['category_attachment'] = 'course-repository/attachments/' . $attachmentName;
            }

            $repository = CourseRepositoryMaster::create($validated);
            
            // Check if AJAX request
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Category created successfully',
                    'data' => $repository
                ]);
            }
            
            return redirect()->route('course-repository.show', $repository->pk)
                ->with('success', 'Repository created successfully');
        } catch (Exception $e) {
            Log::error('Error storing repository: ' . $e->getMessage());
            
            // Check if AJAX request
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to create category: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->back()
                ->withInput()
                ->with('error', 'Failed to create repository');
        }
    }

    /**
     * Show edit repository form
     * GET /course-repository/{pk}/edit
     */
    public function edit($pk)
    {
        try {
            $repository = CourseRepositoryMaster::findOrFail($pk);
            $subtopics = CourseRepositorySubtopic::all();
            
            return view('admin.course-repository.edit', [
                'repository' => $repository,
                'subtopics' => $subtopics,
            ]);
        } catch (Exception $e) {
            Log::error('Error loading edit form: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Repository not found');
        }
    }

    /**
     * Update a repository
     * PUT /course-repository/{pk}
     */
    public function update($pk, Request $request)
    {
        try {
            $repository = CourseRepositoryMaster::findOrFail($pk);
            
            $validated = $request->validate([
                'course_repository_name' => 'required|string|max:500',
                'folder_type' => 'nullable|integer',
                'parent_type' => 'nullable|integer',
                'file_type' => 'nullable|integer',
                'full_path' => 'nullable|string|max:255',
                'course_repository_details' => 'nullable|string|max:1000',
                'category_image' => 'nullable|image|mimes:jpeg,png,jpg,gif|max:2048',
                'category_attachment' => 'nullable|file|mimes:jpeg,png,jpg,gif,pdf,doc,docx,xls,xlsx|max:5120',
            ]);

            $validated['modify_date'] = now();
            $validated['modify_by'] = auth()->id();
            
            // Handle image upload
            if ($request->hasFile('category_image')) {
                // Delete old image if exists
                if (filled($repository->category_image) && \Storage::disk('public')->exists($repository->category_image)) {
                    \Storage::disk('public')->delete($repository->category_image);
                }
                
                // Store new image
                $image = $request->file('category_image');
                $imageName = time() . '_' . uniqid() . '.' . safe_upload_extension($image);
                $image->storeAs('course-repository/categories', $imageName, 'public');
                $validated['category_image'] = 'course-repository/categories/' . $imageName;
            }

            // Handle attachment upload
            if ($request->hasFile('category_attachment')) {
                // Delete old attachment if exists
                if (filled($repository->category_attachment) && \Storage::disk('public')->exists($repository->category_attachment)) {
                    \Storage::disk('public')->delete($repository->category_attachment);
                }

                // Store new attachment
                $attachment = $request->file('category_attachment');
                $attachmentName = time() . '_' . uniqid() . '.' . safe_upload_extension($attachment);
                $attachment->storeAs('course-repository/attachments', $attachmentName, 'public');
                $validated['category_attachment'] = 'course-repository/attachments/' . $attachmentName;
            }

            $repository->update($validated);
            
            // Check if AJAX request
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => true,
                    'message' => 'Category updated successfully',
                    'data' => $repository
                ]);
            }
            
            return redirect()->route('course-repository.show', $repository->pk)
                ->with('success', 'Repository updated successfully');
        } catch (Exception $e) {
            Log::error('Error updating repository: ' . $e->getMessage());
            
            // Check if AJAX request
            if ($request->ajax() || $request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to update category: ' . $e->getMessage()
                ], 500);
            }
            
            return redirect()->back()
                ->withInput()
                ->with('error', 'Failed to update repository');
        }
    }

    /**
     * Delete a repository (soft delete)
     * DELETE /course-repository/{pk}
     */
    public function destroy($pk)
    {
        try {
            $repository = CourseRepositoryMaster::findOrFail($pk);
            
            $repository->update([
                'del_folder_status' => 0,
                'del_folder_date' => now(),
                'delete_by' => auth()->id(),
            ]);
            
            return redirect()->route('course-repository.index')
                ->with('success', 'Repository deleted successfully');
        } catch (Exception $e) {
            Log::error('Error deleting repository: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to delete repository');
        }
    }

    /**
     * Upload document
     * POST /course-repository/{pk}/upload-document
     * 
     * Handles form submission from upload modal:
     * - Inserts metadata into course_repository_details
     * - Uploads files and inserts into course_repository_documents
     */
    /**
     * Per-file upload ceiling in kilobytes, as Laravel's `max:` rule measures it.
     * Applied on both submit (uploadDocument) and update (updateDocument).
     *
     * Note this is the application's limit only. PHP's own upload_max_filesize still
     * applies first and discards a larger file before the request reaches Laravel, so
     * raising this above that ini value has no effect until php.ini is raised too.
     */
    private function uploadMaxKb(): int
    {
        // PHP discards an over-size file before Laravel runs, and because
        // `attachments.*` is nullable the request that arrives then passes
        // validation with no file at all. Configuring a ceiling above what php.ini
        // accepts therefore does not raise the real limit — it just opens a band
        // where the upload silently does nothing.
        //
        // SafeUploadedDocument::maxKilobytes() is the project's existing clamp and
        // is stricter than a bare upload_max_filesize check: it also bounds by
        // post_max_size and leaves 5% headroom for the other multipart fields.
        return SafeUploadedDocument::maxKilobytes((int) config('course_repository.max_file_kb', 25600));
    }

    /** Extensions for the `mimes:` rule, e.g. "pdf". */
    private function uploadAllowedMimes(): string
    {
        return implode(',', (array) config('course_repository.allowed_extensions', []));
    }

    /** Human form of the same list for error messages, e.g. "PDF". */
    private function uploadAllowedTypesLabel(): string
    {
        $types = array_map('strtoupper', (array) config('course_repository.allowed_extensions', []));
        if (count($types) < 2) {
            return implode('', $types);
        }
        $last = array_pop($types);

        return implode(', ', $types) . ' or ' . $last;
    }

    /** Human form of the size cap for error messages, e.g. "19 MB". */
    private function uploadMaxSizeLabel(): string
    {
        // Same helper as uploadMaxKb(), so the number in the message can never
        // disagree with the number the `max:` rule enforces.
        return SafeUploadedDocument::maxLabel((int) config('course_repository.max_file_kb', 25600));
    }

    public function uploadDocument($pk, Request $request)
    {
        try {
            $maxKb = $this->uploadMaxKb();
            $mimes = $this->uploadAllowedMimes();
            $sizeLabel = $this->uploadMaxSizeLabel();
            $typesLabel = $this->uploadAllowedTypesLabel();

            $validated = $request->validate([
                'category' => 'required|string|in:Course,Other,Institutional',
                'course_name' => 'nullable|string',
                'subject_name' => 'nullable|string',
                'timetable_name' => 'nullable|string',
                'session_date' => 'nullable|string',
                'author_name' => 'nullable|string',
                'sector_master' => 'nullable|numeric',
                'ministry_master' => 'nullable|numeric',
                'attachments' => 'nullable|array',
                'attachments.*' => 'nullable|file|mimes:' . $mimes . '|max:' . $maxKb,
                'attachment_titles' => 'nullable|array',
                'attachment_titles.*' => 'nullable|string|max:5000',
                'keywords' => 'nullable|string|max:4000',
                'video_link' => self::VIDEO_LINK_RULES,
                'video_links' => 'nullable|array|max:' . self::MAX_VIDEOS,
                'video_links.*' => self::VIDEO_LINK_RULES,
                // 1 or 0 from a form with the switch; absent when the form has none.
                'video_download_enabled' => 'nullable|boolean',
            ], [
                // Default messages name the raw input ("attachments.0"), which tells the
                // uploader nothing. :position is 1-based and matches the row they filled in.
                'category.required' => 'Please select a category (Course, Other or Institutional).',
                'category.in' => 'Please select a valid category (Course, Other or Institutional).',
                'attachments.*.file' => 'Attachment :position could not be read. Please select the file again.',
                'attachments.*.mimes' => 'Attachment :position must be a ' . $typesLabel . ' file.',
                'attachments.*.max' => 'Attachment :position is larger than ' . $sizeLabel . '. Please upload a smaller file.',
                'attachment_titles.*.max' => 'The title for attachment :position must be 5000 characters or less.',
                'keywords.max' => 'Keywords must be 4000 characters or less.',
                'video_link.max' => 'Video link must be 2000 characters or less.',
                'video_link.regex' => 'Video link must be a web address starting with http:// or https://.',
                'video_links.max' => 'A session can have at most ' . self::MAX_VIDEOS . ' videos.',
                'video_links.*.max' => 'Video link :position must be 2000 characters or less.',
                'video_links.*.regex' => 'Video link :position must be a web address starting with http:// or https://.',
                'sector_master.numeric' => 'Please select a valid Sector.',
                'ministry_master.numeric' => 'Please select a valid Ministry.',
            ]);

            // Get the category
            $category = $validated['category'];
            
            // Get parent course_repository_master to fetch its type
            $parent = CourseRepositoryMaster::findOrFail($pk);
            
            // Build folder hierarchy path from ancestors
            $folderPath = $this->buildFolderPath($parent);
            
            // Step 1: Insert data into course_repository_details table
            $details = new CourseRepositoryDetail([
                'course_repository_master_pk' => $pk,
                'course_repository_type' =>$parent->parent_type,
                'course_master_pk' => $validated['course_name'] ?? null,
                'subject_pk' => $validated['subject_name'] ?? null,
                'topic_pk' => $validated['timetable_name'] ?? null,
                'session_date' => $validated['session_date'] ?? null,
                'author_name' => $validated['author_name'] ?? null,
                'sector_master_pk' => $validated['sector_master'] ?? null,
                'ministry_master_pk' => $validated['ministry_master'] ?? null,
                'keyword' => $validated['keywords'] ?? null,
                // Whether the user side may download that video. The Course and
                // Other forms always post 1 or 0; a form without the switch
                // (Institutional) posts nothing and gets the column default, on —
                // not off, which hid downloads it never offered to change (PR #334 F-017).
                'video_download_enabled' => $request->has('video_download_enabled')
                    ? $request->boolean('video_download_enabled')
                    : true,
                'created_date' => now(),
                'created_by' => auth()->id(),
                'status' => 1,
                'type' => $category === 'Course' ? 'CO' : ($category === 'Other' ? 'OT' : 'IN'),
            ]);
            $details->setVideoLinks($validated['video_links'] ?? [$validated['video_link'] ?? null]);
            $details->save();
            
            // Step 2: Upload and insert documents
            if ($request->hasFile('attachments')) {
                $files = $request->file('attachments');
                $titles = $validated['attachment_titles'] ?? [];
                
                foreach ($files as $index => $file) {
                    if ($file && $file->isValid()) {
                        $this->createDocument($file, $titles[$index] ?? null, $folderPath, [
                            'course_repository_master_pk' => $pk,
                            'course_repository_details_pk' => $details->pk,
                            'course_repository_type' => $parent->parent_type,
                        ]);
                    }
                }
            }
            
            // Return success response
            return response()->json([
                'success' => true,
                'message' => 'Documents uploaded and data saved successfully',
                'detail_pk' => $details->pk,
            ]);
            
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validation error in uploadDocument: ' . json_encode($e->errors()));
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Error uploading document: ' . $e->getMessage() . ' | ' . $e->getFile() . ':' . $e->getLine());
            return response()->json([
                'success' => false,
                'error' => 'Upload failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Delete document (soft delete)
     * DELETE /course-repository/document/{pk}
     */
    public function deleteDocument($pk)
    {
        try {
            $document = CourseRepositoryDocument::findOrFail($pk);
            
            $document->update([
                'del_type' => 0,
                'deleted_date' => now(),
                'deleted_by' => auth()->id(),
            ]);
            
            return response()->json([
                'success' => true,
                'message' => 'Document deleted successfully',
            ]);
        } catch (Exception $e) {
            Log::error('Error deleting document: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Deletion failed',
            ], 500);
        }
    }

    /**
     * Return a single document plus its shared detail metadata, so the edit
     * modal (a reuse of the upload form) can be pre-populated.
     * GET /course-repository/document/{pk}/edit-data
     */
    public function getDocument($pk)
    {
        try {
            $document = CourseRepositoryDocument::with([
                'detail',
                'detail.course',
                'detail.subject',
                'detail.topic',
                'detail.author',
                'detail.sector',
                'detail.ministry',
            ])->findOrFail($pk);
            $detail = $document->detail;

            // Map stored detail type back to the upload form's category labels
            $typeMap = ['CO' => 'Course', 'OT' => 'Other', 'IN' => 'Institutional'];
            $category = $detail ? ($typeMap[$detail->type] ?? 'Course') : 'Course';

            // Legacy imported rows store subject/topic/author foreign keys from the
            // source system rather than local master pks, so the relations above
            // resolve to null. The keyword column was populated at import time as
            // "batch,subject,topic,date,author" — fall back to it when the relation
            // doesn't resolve, same as the documents list (show()/userShow()) already
            // does. Without this the edit modal showed blank Subject/Topic/Author
            // fields for those rows even though the list displayed them correctly.
            $keywordParts = $detail ? array_map('trim', explode(',', (string) $detail->keyword)) : [];

            $courseResolved = $detail ? (bool) $detail->course : false;

            $subjectResolved = $detail ? (bool) $detail->subject : false;
            $subjectName = $detail
                ? (optional($detail->subject)->subject_name ?: ($keywordParts[1] ?? null))
                : null;

            $topicResolved = $detail ? (bool) $detail->topic : false;
            $topicName = $detail
                ? ((optional($detail->topic)->subject_topic ?? optional($detail->topic)->course_repo_topic)
                    ?: ($keywordParts[2] ?? null))
                : null;

            $authorResolved = $detail ? (bool) $detail->author : false;
            $authorLabel = $detail
                ? (optional($detail->author)->full_name ?: ($keywordParts[4] ?? null))
                : null;
            // Value the <select> uses: prefer the real faculty pk, else fall back to the
            // keyword-derived name itself so the front-end has something non-empty to
            // inject as an option (the raw author_name column is null on these rows).
            $authorValue = $detail ? ($detail->author_name ?: $authorLabel) : null;

            $ministryResolved = $detail ? (bool) $detail->ministry : false;

            return response()->json([
                'success' => true,
                'data' => [
                    'pk' => $document->pk,
                    'file_title' => $document->file_title,
                    'upload_document' => $document->upload_document,
                    // Inline URL (storage symlink, served inline — not the forced-download
                    // route) so the edit modal can show an image thumbnail. Null when the
                    // path is unresolved; the front-end falls back to a file-type icon.
                    'file_url' => $document->public_file_url,
                    'category' => $category,
                    // The session's other files, so the modal shows what is already there
                    // before more are added.
                    'session_files' => $detail
                        ? $detail->documents()->active()->where('pk', '!=', $document->pk)->orderBy('pk')->get()
                            ->map(fn ($doc) => [
                                'title' => $doc->file_title ?: $doc->upload_document,
                                'url' => route('course-repository.document.download', $doc->pk),
                            ])->values()
                        : [],
                    'detail' => $detail ? [
                        'course_master_pk' => $detail->course_master_pk,
                        'course_name' => optional($detail->course)->course_name,
                        'course_resolved' => $courseResolved,
                        'subject_pk' => $detail->subject_pk,
                        'subject_name' => $subjectName,
                        'subject_resolved' => $subjectResolved,
                        'topic_pk' => $detail->topic_pk,
                        'topic_name' => $topicName,
                        'topic_resolved' => $topicResolved,
                        'session_date' => $detail->session_date
                            ? $detail->session_date->format('Y-m-d')
                            : null,
                        'author_name' => $authorValue,
                        'author_label' => $authorLabel,
                        'author_resolved' => $authorResolved,
                        'sector_master_pk' => $detail->sector_master_pk,
                        'sector_name' => optional($detail->sector)->sector_name,
                        'ministry_master_pk' => $detail->ministry_master_pk,
                        'ministry_name' => optional($detail->ministry)->ministry_name,
                        'ministry_resolved' => $ministryResolved,
                        'keyword' => $detail->keyword,
                        'videolink' => $detail->videolink,
                        'video_links' => $detail->video_links,
                        'video_download_enabled' => (bool) $detail->video_download_enabled,
                    ] : null,
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Error fetching document for edit: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Could not load document',
            ], 500);
        }
    }

    /**
     * Update a document's title/file and its shared detail metadata.
     * POST /course-repository/document/{pk}/update
     */
    public function updateDocument($pk, Request $request)
    {
        try {
            $maxKb = $this->uploadMaxKb();
            $mimes = $this->uploadAllowedMimes();
            $sizeLabel = $this->uploadMaxSizeLabel();
            $typesLabel = $this->uploadAllowedTypesLabel();

            $validated = $request->validate([
                'category' => 'nullable|string|in:Course,Other,Institutional',
                'file_title' => 'nullable|string|max:5000',
                'document_file' => 'nullable|file|mimes:' . $mimes . '|max:' . $maxKb,
                // Further files for the same session, next to the document being edited.
                'attachments' => 'nullable|array',
                'attachments.*' => 'nullable|file|mimes:' . $mimes . '|max:' . $maxKb,
                'attachment_titles' => 'nullable|array',
                'attachment_titles.*' => 'nullable|string|max:5000',
                'course_name' => 'nullable|string',
                'subject_name' => 'nullable|string',
                'timetable_name' => 'nullable|string',
                'session_date' => 'nullable|string',
                'author_name' => 'nullable|string',
                'sector_master' => 'nullable|numeric',
                'ministry_master' => 'nullable|numeric',
                'keywords' => 'nullable|string|max:4000',
                'video_link' => self::VIDEO_LINK_RULES,
                'video_links' => 'nullable|array|max:' . self::MAX_VIDEOS,
                'video_links.*' => self::VIDEO_LINK_RULES,
                // 1 or 0 from a form with the switch; absent when the form has none.
                'video_download_enabled' => 'nullable|boolean',
            ], [
                'category.in' => 'Please select a valid category (Course, Other or Institutional).',
                'document_file.file' => 'The document could not be read. Please select the file again.',
                'document_file.mimes' => 'The document must be a ' . $typesLabel . ' file.',
                'document_file.max' => 'The document is larger than ' . $sizeLabel . '. Please upload a smaller file.',
                'file_title.max' => 'The document title must be 5000 characters or less.',
                'attachments.*.file' => 'New attachment :position could not be read. Please select the file again.',
                'attachments.*.mimes' => 'New attachment :position must be a ' . $typesLabel . ' file.',
                'attachments.*.max' => 'New attachment :position is larger than ' . $sizeLabel . '. Please upload a smaller file.',
                'attachment_titles.*.max' => 'The title for new attachment :position must be 5000 characters or less.',
                'keywords.max' => 'Keywords must be 4000 characters or less.',
                'video_link.max' => 'Video link must be 2000 characters or less.',
                'video_link.regex' => 'Video link must be a web address starting with http:// or https://.',
                'video_links.max' => 'A session can have at most ' . self::MAX_VIDEOS . ' videos.',
                'video_links.*.max' => 'Video link :position must be 2000 characters or less.',
                'video_links.*.regex' => 'Video link :position must be a web address starting with http:// or https://.',
                'sector_master.numeric' => 'Please select a valid Sector.',
                'ministry_master.numeric' => 'Please select a valid Ministry.',
            ]);

            $document = CourseRepositoryDocument::findOrFail($pk);

            // All or nothing: a half-saved edit would keep the added files, and saving
            // again would add them a second time.
            $replaced = null;
            $this->storedPaths = [];
            DB::beginTransaction();
            try {
                // ---- Document-level fields (title + optional file replacement) ----
                $document->file_title = $validated['file_title'] ?? $document->file_title;

                // The same hierarchical folder used at upload time
                $parent = CourseRepositoryMaster::find($document->course_repository_master_pk);
                $storageFolder = $parent
                    ? trim($this->buildFolderPath($parent), '/')
                    : 'course_repository';

                if ($request->hasFile('document_file')) {
                    $file = $request->file('document_file');
                    if ($file->isValid()) {
                        // Resolved while the document still points at the old file; deleted
                        // only once the whole edit is saved.
                        $replaced = $this->resolveDocumentLocation($document);
                        [$fileName, $filePath] = $this->storeDocumentFile($file, $storageFolder);

                        $document->upload_document = $fileName;
                        $document->full_path = $filePath;
                    }
                }

                $document->save();

                // ---- Further files added to the same session ----
                foreach ($request->file('attachments', []) as $index => $file) {
                    if ($file && $file->isValid()) {
                        $this->createDocument($file, $validated['attachment_titles'][$index] ?? null, $storageFolder, [
                            'course_repository_master_pk' => $document->course_repository_master_pk,
                            'course_repository_details_pk' => $document->course_repository_details_pk,
                            'course_repository_type' => $document->course_repository_type,
                        ]);
                    }
                }

                // ---- Shared detail-level metadata ----
                $detail = $document->detail;
                if ($detail) {
                    $category = $validated['category'] ?? null;
                    $typeMap = ['Course' => 'CO', 'Other' => 'OT', 'Institutional' => 'IN'];

                    $detail->course_master_pk = $validated['course_name'] ?? $detail->course_master_pk;
                    $detail->subject_pk = $validated['subject_name'] ?? $detail->subject_pk;
                    $detail->topic_pk = $validated['timetable_name'] ?? $detail->topic_pk;
                    $detail->session_date = $validated['session_date'] ?? $detail->session_date;
                    $detail->author_name = $validated['author_name'] ?? $detail->author_name;
                    // Sector/Ministry are optional and clearable: when the field is submitted
                    // (even as null via ConvertEmptyStringsToNull) honour it so the value can be
                    // un-set; only fall back to the existing value when the key is absent entirely.
                    $detail->sector_master_pk = array_key_exists('sector_master', $validated)
                        ? $validated['sector_master']
                        : $detail->sector_master_pk;
                    $detail->ministry_master_pk = array_key_exists('ministry_master', $validated)
                        ? $validated['ministry_master']
                        : $detail->ministry_master_pk;
                    $detail->keyword = $validated['keywords'] ?? $detail->keyword;
                    // Clearable like Sector / Ministry above: a submitted empty field
                    // (null via ConvertEmptyStringsToNull) removes the link; only an absent
                    // key keeps it (PR #334 F-033).
                    // video_links is the whole list; video_link replaces only the first one.
                    if (array_key_exists('video_links', $validated)) {
                        $detail->setVideoLinks($validated['video_links'] ?? []);
                    } elseif (array_key_exists('video_link', $validated)) {
                        $detail->setVideoLinks([$validated['video_link'], ...($detail->additional_videolinks ?? [])]);
                    }
                    // Only an edit form that shows the switch posts it (always 1 or 0);
                    // without it the stored choice stands (PR #334 F-017).
                    if ($request->has('video_download_enabled')) {
                        $detail->video_download_enabled = $request->boolean('video_download_enabled');
                    }
                    if ($category && isset($typeMap[$category])) {
                        $detail->type = $typeMap[$category];
                    }
                    $detail->modify_by = auth()->id();
                    $detail->modify_date = now();
                    $detail->save();
                }

                DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                Storage::disk(self::documentDisk())->delete($this->storedPaths);

                throw $e;
            }

            // Remove the replaced file if we could resolve it. Resolved by location, not
            // by a fixed disk name — a replaced document may still have its previous copy
            // on the legacy public disk, and leaving that behind would keep the old
            // version publicly readable forever. Kept while another document still uses it.
            if ($replaced && ! $this->isFileUsedByLiveDocument($replaced)) {
                Storage::disk($replaced['disk'])->delete($replaced['path']);
            }

            return response()->json([
                'success' => true,
                'message' => 'Document updated successfully',
            ]);
        } catch (\Illuminate\Validation\ValidationException $e) {
            Log::error('Validation error in updateDocument: ' . json_encode($e->errors()));
            return response()->json([
                'success' => false,
                'error' => 'Validation failed',
                'errors' => $e->errors(),
            ], 422);
        } catch (Exception $e) {
            Log::error('Error updating document: ' . $e->getMessage());
            return response()->json([
                'success' => false,
                'error' => 'Update failed: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Download document
     * GET /course-repository/document/{pk}/download
     */
    public function downloadDocument($pk)
    {
        try {
            $document = $this->findReadableDocument($pk);

            if (!$document->full_path && !$document->normalized_full_path) {
                return redirect()->back()->with('error', 'File not found');
            }

            $this->logDocumentRead($document, 'download');

            $location = $this->resolveDocumentLocation($document);
            if (!$location) {
                Log::error('Course repository file not found', [
                    'document_pk' => $document->pk,
                    'full_path' => $document->full_path,
                    'normalized_full_path' => $document->normalized_full_path,
                ]);
                return redirect()->back()->with('error', 'File not found in storage');
            }

            // Get original filename without timestamp prefix
            $originalName = preg_replace('/^\d+_[a-f0-9]+_/', '', $document->upload_document);

            return Storage::disk($location['disk'])->download($location['path'], $originalName);
        } catch (Exception $e) {
            Log::error('Error downloading document: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Download failed: ' . $e->getMessage());
        }
    }

    /**
     * Download every live file of one session as a ZIP.
     * GET /course-repository/session/{detailPk}/download
     */
    public function downloadSessionDocuments($detailPk)
    {
        $zipPath = null;

        try {
            $detail = CourseRepositoryDetail::with('topic')->findOrFail($detailPk);
            $documents = $detail->documents()->active()->orderBy('pk')->get();

            $zipPath = tempnam(sys_get_temp_dir(), 'crzip');
            $zip = new \ZipArchive();
            if ($zip->open($zipPath, \ZipArchive::OVERWRITE) !== true) {
                throw new Exception('Could not create the ZIP file.');
            }

            $added = 0;
            $missing = [];
            foreach ($documents as $index => $document) {
                $title = $document->file_title ?: $document->upload_document;
                $location = $this->resolveDocumentLocation($document);
                if (! $location) {
                    $missing[] = $title;
                    continue;
                }

                // Numbered, so two files with the same title both stay in the ZIP.
                $extension = pathinfo($location['path'], PATHINFO_EXTENSION);
                $name = ($index + 1) . ' - ' . $this->downloadName(preg_replace('/\.' . preg_quote($extension, '/') . '$/i', '', $title), 'document')
                    . ($extension !== '' ? '.' . $extension : '');
                if (! $zip->addFile(Storage::disk($location['disk'])->path($location['path']), $name)) {
                    throw new Exception('Could not add a file to the ZIP.');
                }
                $zip->setCompressionName($name, \ZipArchive::CM_STORE); // PDFs are already compressed
                $this->logDocumentRead($document, 'session-zip');
                $added++;
            }

            if ($added === 0) {
                $zip->close();
                @unlink($zipPath);

                return redirect()->back()->with('error', 'No files found for this session');
            }
            // An incomplete ZIP must say so, or the user believes they have everything.
            if ($missing) {
                Log::error('Course repository session files not found', ['detail_pk' => $detail->pk, 'files' => $missing]);
                $zip->addFromString('MISSING FILES.txt', "These files could not be found on the server:\r\n" . implode("\r\n", $missing));
            }
            if (! $zip->close()) {
                throw new Exception('Could not write the ZIP file.');
            }

            return response()
                ->download($zipPath, $this->downloadName((string) optional($detail->topic)->subject_topic, 'session-files') . '.zip', ['Content-Type' => 'application/zip'])
                ->deleteFileAfterSend(true);
        } catch (Exception $e) {
            if ($zipPath) {
                @unlink($zipPath);
            }
            Log::error('Error downloading session files: ' . $e->getMessage());

            return redirect()->back()->with('error', 'Download failed. Please try again.');
        }
    }

    /**
     * Whether a live document points to this file; imported sessions can share one.
     * Rows store the path in several forms, so candidates are found by file name and
     * compared by where they resolve to.
     *
     * @param  array{disk: string, path: string}  $location
     */
    private function isFileUsedByLiveDocument(array $location): bool
    {
        return CourseRepositoryDocument::active()
            ->where('full_path', 'like', '%' . basename($location['path']))
            ->get()
            ->contains(fn ($document) => $this->resolveDocumentLocation($document) === $location);
    }

    /** A title made safe as a file name (no path or reserved characters). */
    private function downloadName(string $title, string $fallback): string
    {
        $name = trim(preg_replace('/[^A-Za-z0-9 _\-().]+/', ' ', $title), ' .');

        return $name !== '' ? mb_substr($name, 0, 100) : $fallback;
    }

    /**
     * Store an uploaded file and add its course_repository_documents row.
     *
     * @param  array<string, mixed>  $owner  the folder and session the file belongs to
     */
    private function createDocument($file, ?string $title, string $folder, array $owner): void
    {
        [$fileName, $filePath] = $this->storeDocumentFile($file, $folder);

        CourseRepositoryDocument::create($owner + [
            'upload_document' => $fileName,
            'file_title' => $title ?? $file->getClientOriginalName(),
            'full_path' => $filePath,
            'del_type' => 1, // 1 = active, 0 = deleted
        ]);
    }

    /**
     * Private disk: these documents are access-controlled and must not be reachable
     * through public/storage. Reads go through streamDocument()/downloadDocument().
     *
     * @return array{0: string, 1: string}  file name, path on the document disk
     */
    private function storeDocumentFile($file, string $folder): array
    {
        $folder = trim($folder, '/');
        $fileName = $this->buildDocumentFileName($file);

        // The name is unique only to the second, so two same-named files in one request
        // would otherwise overwrite each other.
        $base = pathinfo($fileName, PATHINFO_FILENAME);
        $extension = pathinfo($fileName, PATHINFO_EXTENSION);
        for ($n = 2; Storage::disk(self::documentDisk())->exists($folder . '/' . $fileName); $n++) {
            $fileName = $base . '_' . $n . ($extension !== '' ? '.' . $extension : '');
        }

        $path = $file->storeAs($folder, $fileName, self::documentDisk());
        if ($path === false) {
            throw new Exception('The file could not be saved to storage.');
        }
        $this->storedPaths[] = $path;

        return [$fileName, $path];
    }

    /**
     * Storage filename: original name kept up front (so it's recognizable in the
     * documents list / file explorer), timestamp suffix only for uniqueness.
     */
    private function buildDocumentFileName($file): string
    {
        $originalName = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $safeName = trim(preg_replace('/[^A-Za-z0-9_\-]+/', '_', $originalName), '_');
        $safeName = $safeName !== '' ? $safeName : 'file';
        $extension = safe_upload_extension($file, '');

        return $safeName . '_' . time() . ($extension ? '.' . $extension : '');
    }

    /**
     * Resolve file path variations and return a valid relative path for public disk.
     */
    /**
     * Stream a document inline for the in-page PDF viewer.
     *
     * This exists so the viewer never needs a /storage URL. The old iframe pointed at
     * asset('storage/…'), which the web server serves before Laravel loads — meaning the
     * document was readable by anyone with the link, logged in or not. Routed through the
     * controller, the request at least passes the `auth` middleware first.
     *
     * NOTE: authentication only. Whether a given user may read a given document is a
     * separate object-level question this controller has never answered — see the
     * follow-up raised with the Course Repository module owner.
     */
    public function streamDocument($pk)
    {
        try {
            $document = $this->findReadableDocument($pk);

            $location = $this->resolveDocumentLocation($document);
            if (!$location) {
                abort(404);
            }

            $this->logDocumentRead($document, 'stream');

            $name = preg_replace('/^\d+_[a-f0-9]+_/', '', (string) $document->upload_document);

            // Inline, so the browser's PDF viewer renders it in place rather than
            // downloading. Content-Type is forced: guessing from a stored filename is
            // how an uploaded file ends up executing as something else.
            return Storage::disk($location['disk'])->response($location['path'], $name, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => 'inline; filename="' . addslashes($name) . '"',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        } catch (Exception $e) {
            Log::error('Error streaming document: ' . $e->getMessage());
            abort(404);
        }
    }

    /**
     * Resolve a document for a read action, or 404.
     *
     * Enforces `del_type = 1`. Every other read path in this controller filters on it
     * (the listings at :138, :1053, :1506, :1814 and the counters at :1921, :1931), but
     * the two file-serving actions used a bare findOrFail() — so a document an admin had
     * deleted stayed downloadable indefinitely. deleteDocument() is a soft delete; the
     * file is never removed from disk, which is what made that gap silent.
     */
    private function findReadableDocument($pk): CourseRepositoryDocument
    {
        return CourseRepositoryDocument::where('pk', $pk)
            ->where('del_type', 1)
            ->firstOrFail();
    }

    /**
     * Record who read which document.
     *
     * These routes serve institutional material to every authenticated user, so without
     * a log there is no way to tell ordinary use from someone walking the id range. This
     * does not restrict anything — it makes the reading visible.
     */
    private function logDocumentRead(CourseRepositoryDocument $document, string $via): void
    {
        Log::info('course_repository.document.read', [
            'document_pk' => $document->pk,
            'via' => $via,
            'user_id' => auth()->id(),
            'ip' => request()->ip(),
        ]);
    }

    /** Disk new uploads are written to. Private — see config/course_repository.php. */
    public static function documentDisk(): string
    {
        return (string) config('course_repository.disk', 'local');
    }

    /** Disk documents uploaded before the private-disk change still live on. */
    public static function legacyDocumentDisk(): string
    {
        return (string) config('course_repository.legacy_disk', 'public');
    }

    /**
     * Where a document's file actually is, as ['disk' => …, 'path' => …], or null.
     *
     * The private disk is checked first so a migrated file is never served from the
     * public one; the legacy disk is the fallback for documents uploaded before the
     * move. Callers must stream through this rather than building a /storage URL.
     */
    private function resolveDocumentLocation(CourseRepositoryDocument $document): ?array
    {
        $private = self::documentDisk();
        $legacy = self::legacyDocumentDisk();

        $path = $this->resolveDocumentRelativePath($document, $private);
        if ($path !== null) {
            return ['disk' => $private, 'path' => $path];
        }

        $path = $this->resolveDocumentRelativePath($document, $legacy);
        if ($path === null) {
            return null;
        }

        // Found on the public disk. Move it before serving.
        //
        // The bulk move runs as a migration, but that only helps where `migrate` is
        // actually run on deploy, and the console command only helps if someone
        // remembers it. Neither is a property of the code. Relocating on read means any
        // document reachable through the application secures itself the first time it is
        // opened, with no operational step at all.
        //
        // Best-effort: if the move fails the file is still served from where it is, so a
        // read never breaks because of a housekeeping failure.
        if ($this->relocateLegacyDocument($legacy, $private, $path)) {
            return ['disk' => $private, 'path' => $path];
        }

        // A failed move has two very different causes and they need different answers.
        //
        // The copy genuinely failed        -> the file is still on the legacy disk, serve it.
        // A CONCURRENT request already     -> the legacy copy is gone. Falling back to it
        // finished its own move               would hand the caller a path to a file that
        //                                     no longer exists, i.e. a 500 on a read.
        //
        // Re-checking the private disk distinguishes them. Ordered private-first so the
        // secured copy always wins.
        if (Storage::disk($private)->exists($path)) {
            return ['disk' => $private, 'path' => $path];
        }

        return Storage::disk($legacy)->exists($path)
            ? ['disk' => $legacy, 'path' => $path]
            : null;
    }

    /**
     * Copy a legacy file onto the private disk and drop the public copy.
     *
     * Size is verified before the delete: a truncated or empty write must not be allowed
     * to destroy the only remaining copy.
     */
    private function relocateLegacyDocument(string $from, string $to, string $path): bool
    {
        try {
            $stream = Storage::disk($from)->readStream($path);
            if (! is_resource($stream)) {
                return false;
            }

            Storage::disk($to)->writeStream($path, $stream);
            if (is_resource($stream)) {
                fclose($stream);
            }

            // Both sizes are read defensively: a concurrent mover may have deleted the
            // source between the copy and this check, and size() on a missing file
            // throws rather than returning null.
            if (! Storage::disk($to)->exists($path) || ! Storage::disk($from)->exists($path)) {
                return false;
            }

            if (Storage::disk($to)->size($path) !== Storage::disk($from)->size($path)) {
                return false;
            }

            Storage::disk($from)->delete($path);

            Log::info('course_repository.document.relocated', ['path' => $path]);

            return true;
        } catch (\Throwable $e) {
            Log::warning('course_repository.document.relocate_failed', [
                'path' => $path,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    private function resolveDocumentRelativePath(CourseRepositoryDocument $document, ?string $disk = null): ?string
    {
        $disk = $disk ?: self::legacyDocumentDisk();
        $candidates = [];

        if ($document->normalized_full_path) {
            $candidates[] = ltrim(str_replace('\\', '/', $document->normalized_full_path), '/');
        }

        if ($document->full_path) {
            $rawPath = trim((string) $document->full_path);
            $rawPath = preg_replace('#^https?://[^/]+/#i', '', $rawPath);
            $rawPath = str_replace('\\', '/', $rawPath);
            $rawPath = preg_replace('#^/?storage/app/public/#', '', $rawPath);
            $rawPath = preg_replace('#^/?storage/#', '', $rawPath);
            $rawPath = preg_replace('#^/?app/public/#', '', $rawPath);
            $rawPath = ltrim($rawPath, '/');
            if ($rawPath !== '') {
                $candidates[] = $rawPath;
            }
        }

        $candidates = array_values(array_unique(array_filter($candidates)));

        // Backward compatibility: many old rows don't include base repository folder
        // in full_path, while files are physically stored under one of these roots.
        $prefixedCandidates = [];
        foreach ($candidates as $candidate) {
            $normalizedCandidate = ltrim(str_replace('\\', '/', $candidate), '/');

            $prefixedCandidates[] = $candidate;
            $prefixedCandidates[] = 'course_repository/' . $normalizedCandidate;
            $prefixedCandidates[] = 'course-repository/' . $normalizedCandidate;
            $prefixedCandidates[] = 'Course Repository/' . $normalizedCandidate;

            // Base folder replacement fallbacks (important for env mismatch)
            $prefixedCandidates[] = preg_replace('#^course_repository/#', 'course-repository/', $normalizedCandidate);
            $prefixedCandidates[] = preg_replace('#^course-repository/#', 'course_repository/', $normalizedCandidate);
            $prefixedCandidates[] = preg_replace('#^Course Repository/#', 'course-repository/', $normalizedCandidate);
            $prefixedCandidates[] = preg_replace('#^Course Repository/#', 'course_repository/', $normalizedCandidate);
        }
        $candidates = array_values(array_unique(array_filter($prefixedCandidates)));

        foreach ($candidates as $candidate) {
            if (!is_string($candidate) || trim($candidate) === '') {
                continue;
            }
            if (Storage::disk($disk)->exists($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * Search repositories and documents
     * GET /course-repository/search
     */
    public function search(Request $request)
    {
        try {
            $keyword = $request->input('keyword', '');
            
            if (empty($keyword)) {
                return response()->json([
                    'repositories' => [],
                    'documents' => [],
                ]);
            }
            
            $repositories = CourseRepositoryMaster::where('del_folder_status', 1)
                ->where('course_repository_name', 'like', '%' . $keyword . '%')
                ->limit(10)
                ->get();
            
            $documents = CourseRepositoryDocument::where('del_type', 1)
                ->where(function($query) use ($keyword) {
                    $query->where('file_title', 'like', '%' . $keyword . '%')
                        ->orWhere('upload_document', 'like', '%' . $keyword . '%');
                })
                ->limit(10)
                ->get();
            
            return response()->json([
                'repositories' => $repositories,
                'documents' => $documents,
            ]);
        } catch (Exception $e) {
            Log::error('Error in search: ' . $e->getMessage());
            return response()->json(['error' => 'Search failed'], 500);
        }
    }

    /**
     * Get all courses (AJAX endpoint)
     * GET /course-repository/courses
     */
    public function getCourses()
    {
        try {
            $courses = CourseMaster::where('course_active_inactive', 1)
                ->select('pk', 'course_name')
                ->orderBy('course_name')
                ->get();

            return response()->json(['success' => true, 'data' => $courses]);
        } catch (Exception $e) {
            Log::error('Error in getCourses: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to load courses'], 500);
        }
    }

    /**
     * Get subjects by course (AJAX endpoint)
     * GET /course-repository/subjects/{coursePk}
     */
    public function getSubjectsByCourse($coursePk, Request $request)
    {
        try {
            // Support both route parameter and query parameter for flexibility
            if (!$coursePk) {
                $coursePk = $request->query('course_pk');
            }
            
            if (!$coursePk) {
                return response()->json(['success' => false, 'data' => []], 422);
            }

            // Get all subjects that are mapped to this course in course_repository_details
             $subjects = SubjectMaster::distinct()
                ->join('timetable', 'subject_master.pk', '=', 'timetable.subject_master_pk')
                ->where('timetable.course_master_pk', $coursePk)
                ->where('subject_master.active_inactive', 1)
                ->select('subject_master.pk', 'subject_master.subject_name')
                ->get();

            return response()->json(['success' => true, 'data' => $subjects]);
        } catch (Exception $e) {
            Log::error('Error in getSubjectsByCourse: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to load subjects'], 500);
        }
    }

    /**
     * Get topics by subject (AJAX endpoint)
     * GET /course-repository/topics/{subjectPk}?course_master_pk={coursePk}
     */
    public function getTopicsBySubject($subjectPk, Request $request)
    {
        try {
            // Support both route parameter and query parameter for flexibility
            if (!$subjectPk) {
                $subjectPk = $request->query('subject_pk');
            }

            // Get coursePk from query parameter
            $coursePk = $request->query('course_master_pk');

            if (!$subjectPk) {
                return response()->json(['success' => false, 'data' => []], 422);
            }

            // A subject can be shared across many courses in the timetable table, so
            // without the course scope this would return every topic ever taught under
            // this subject, regardless of course. Fail closed (empty list) rather than
            // silently falling back to the unscoped, cross-course result.
            if (!$coursePk) {
                return response()->json(['success' => true, 'data' => []]);
            }

            // Get all topics that are mapped to this subject AND course in the timetable
            $topics = Timetable::distinct()
                ->leftJoin('faculty_master', 'timetable.faculty_master', '=', 'faculty_master.pk')
                ->where('timetable.subject_master_pk', $subjectPk)
                ->where('timetable.course_master_pk', $coursePk)
                ->select('timetable.pk', 'timetable.subject_topic', 'faculty_master.full_name as faculty_name', 'timetable.START_DATE')
                ->get();

            return response()->json(['success' => true, 'data' => $topics]);
        } catch (Exception $e) {
            Log::error('Error in getTopicsBySubject: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to load topics'], 500);
        }
    }

    /**
     * Get session date by topic (AJAX endpoint)
     * GET /course-repository/session-dates?topic_pk=X
     */
    public function getSessionDateByTopic(Request $request)
    {
        try {
            $topicPk = $request->query('topic_pk');
            
            if (!$topicPk) {
                return response()->json(['success' => false, 'data' => []]);
            }

            // Get session dates for this topic from course_repository_details
            $sessionDates = Timetable::where('pk', $topicPk)
                ->distinct()
                ->select('START_DATE')
                ->orderBy('START_DATE', 'desc')
                ->get()
                ->map(function($item) {
                    $date = $item->START_DATE;
                    
                    // Convert string to Carbon if needed
                    if (is_string($date)) {
                        try {
                            $date = \Carbon\Carbon::createFromFormat('Y-m-d', $date) 
                                 ?: \Carbon\Carbon::parse($date);
                        } catch (\Exception $e) {
                            return [
                                'session_date' => null,
                                'display' => 'No Date'
                            ];
                        }
                    }
                    
                    return [
                        'session_date' => $date ? $date->format('Y-m-d') : null,
                        'display' => $date ? $date->format('d-m-Y') : 'No Date'
                    ];
                });

            return response()->json(['success' => true, 'data' => $sessionDates]);
        } catch (Exception $e) {
            Log::error('Error in getSessionDateByTopic: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to load session dates'], 500);
        }
    }

    /**
     * Get authors/faculty by topic (AJAX endpoint)
     * GET /course-repository/authors-by-topic?topic_pk=X
     */
    public function getAuthorsByTopic(Request $request)
    {
        try {
            $topicPk = $request->query('topic_pk');
            
            if (!$topicPk) {
                return response()->json(['success' => false, 'data' => []]);
            }

            // Get distinct faculty/authors for this topic from course_repository_details
            $authors = FacultyMaster::distinct()
                ->join('timetable', 'faculty_master.pk', '=', 'timetable.faculty_master')
                ->where('timetable.pk', $topicPk)
                ->select('faculty_master.pk', 'faculty_master.full_name')
                ->get();

            return response()->json(['success' => true, 'data' => $authors]);
        } catch (Exception $e) {
            Log::error('Error in getAuthorsByTopic: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to load authors'], 500);
        }
    }

    /**
     * Get groups by course (AJAX endpoint)
     * GET /course-repository/groups?course_pk=X
     */
    public function getGroupsByCourse(Request $request)
    {
        try {
            $coursePk = $request->query('course_pk');
            
            if (!$coursePk) {
                return response()->json(['success' => false, 'data' => []]);
            }

            $groups = \DB::table('timetable as t')
                ->join('subject_master as sm', 't.subject_master_pk', '=', 'sm.pk')
                ->where('t.course_master_pk', $coursePk)
                ->where('t.active_inactive', 1)
                ->select(
                    'sm.pk',
                    'sm.subject_name'
                )
                ->groupBy('sm.pk', 'sm.subject_name')
                ->orderBy('sm.subject_name')
                ->get();

            return response()->json(['success' => true, 'data' => $groups]);
        } catch (Exception $e) {
            Log::error('Error fetching groups: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to load groups'], 500);
        }
    }

    /**
     * Get timetables by group (AJAX endpoint)
     * GET /course-repository/timetables?group_pk=X
     */
    public function getTimetablesByGroup(Request $request)
    {
        try {
            $subjectPk = $request->query('group_pk'); // Actually subject_master_pk
            $coursePk = $request->query('course_master_pk');
            
            if (!$subjectPk || !$coursePk) {
                return response()->json(['success' => false, 'data' => []]);
            }

            $timetables = \DB::table('timetable as t')
                ->leftJoin('faculty_master as fm', 't.faculty_master', '=', 'fm.pk')
                ->where('t.subject_master_pk', $subjectPk)
                ->where('t.course_master_pk', $coursePk)
                ->where('t.active_inactive', 1)
                ->select(
                    't.pk',
                    't.subject_topic',
                    't.START_DATE',
                    't.END_DATE',
                    't.class_session',
                    'fm.full_name as faculty_name'
                )
                ->orderBy('t.START_DATE', 'desc')
                ->get()
                ->map(function($item) {
                    $dateStr = $item->START_DATE ? date('d-m-Y', strtotime($item->START_DATE)) : '';
                    $facultyStr = $item->faculty_name ? ' - ' . $item->faculty_name : '';
                    $item->display = $item->subject_topic . ' (' . $dateStr . ')' . $facultyStr;
                    return $item;
                });

            return response()->json(['success' => true, 'data' => $timetables]);
        } catch (Exception $e) {
            Log::error('Error fetching timetables: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to load timetables'], 500);
        }
    }

    /**
     * Get ministries by sector (AJAX endpoint)
     * GET /course-repository/ministries?sector_pk=X
     */
    public function getMynostriesBySector(Request $request)
    {
        try {
            $sectorPk = $request->query('sector_pk');
            
            if (!$sectorPk) {
                return response()->json(['success' => false, 'message' => 'Sector PK is required'], 400);
            }

            $ministries = MinistryMaster::where('sector_master_pk', $sectorPk)
                ->where('status', 1)
                ->orderBy('ministry_name')
                ->get(['pk', 'ministry_name']);

            return response()->json(['success' => true, 'data' => $ministries]);
        } catch (Exception $e) {
            Log::error('Error fetching ministries: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Error fetching ministries'], 500);
        }
    }

    /**
     * Get every timetable session for a course on a given date (AJAX endpoint).
     * Each row carries the subject, topic and faculty; the front-end fills those
     * fields when a single row matches and offers dropdowns when several do.
     * GET /course-repository/sessions-by-course-date?course_pk=X&session_date=Y-m-d
     */
    public function getSessionsByCourseDate(Request $request)
    {
        try {
            $coursePk = $request->query('course_pk');
            $sessionDate = $request->query('session_date');

            if (!$coursePk || !$sessionDate) {
                return response()->json(['success' => false, 'data' => []], 422);
            }

            // F-278-03: Validate date format before using in a DB query.
            $parsedDate = \DateTime::createFromFormat('Y-m-d', (string) $sessionDate);
            if (!$parsedDate || $parsedDate->format('Y-m-d') !== (string) $sessionDate) {
                return response()->json(['success' => false, 'data' => []], 422);
            }

            // NOTE: timetable.faculty_master is NOT a plain fk — it stores a JSON
            // array of faculty pks, e.g. ["84"] or ["110","22"] (a session can have
            // several co-faculty). So it can't be joined directly; we parse it below
            // and resolve names in one lookup.
            $rows = Timetable::leftJoin('subject_master', 'timetable.subject_master_pk', '=', 'subject_master.pk')
                ->where('timetable.course_master_pk', $coursePk)
                ->whereBetween('timetable.START_DATE', [$sessionDate . ' 00:00:00', $sessionDate . ' 23:59:59'])
                ->select(
                    'timetable.pk',
                    'timetable.subject_master_pk',
                    'subject_master.subject_name',
                    'timetable.subject_topic',
                    'timetable.faculty_master'
                )
                ->get();

            // Collect every referenced faculty pk across all rows, resolve their
            // names in a single query, then attach an authors: [{pk, name}] list.
            $rowFaculty = [];
            $facultyIds = [];
            foreach ($rows as $i => $row) {
                $ids = $this->parseFacultyIds($row->faculty_master);
                $rowFaculty[$i] = $ids;
                foreach ($ids as $id) {
                    $facultyIds[$id] = true;
                }
            }

            $names = [];
            if (!empty($facultyIds)) {
                $names = FacultyMaster::whereIn('pk', array_keys($facultyIds))
                    ->pluck('full_name', 'pk')
                    ->toArray();
            }

            $data = [];
            foreach ($rows as $i => $row) {
                $authors = [];
                foreach ($rowFaculty[$i] as $id) {
                    $authors[] = [
                        'pk' => $id,
                        'name' => $names[$id] ?? ('Faculty #' . $id),
                    ];
                }
                $data[] = [
                    'pk' => $row->pk,
                    'subject_master_pk' => $row->subject_master_pk,
                    'subject_name' => $row->subject_name,
                    'subject_topic' => $row->subject_topic,
                    'authors' => $authors,
                ];
            }

            return response()->json(['success' => true, 'data' => $data]);
        } catch (Exception $e) {
            Log::error('Error in getSessionsByCourseDate: ' . $e->getMessage());
            return response()->json(['success' => false, 'error' => 'Failed to load sessions'], 500);
        }
    }

    /**
     * Parse timetable.faculty_master into a list of faculty pks.
     * The column holds a JSON array of pks (["84"], ["110","22"]); this also
     * tolerates a bare "84" or a comma-separated "84,90" as a fallback.
     */
    private function parseFacultyIds($raw)
    {
        if ($raw === null || $raw === '') {
            return [];
        }

        $ids = [];
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            foreach ($decoded as $v) {
                $v = trim((string) $v);
                if ($v !== '') {
                    $ids[] = $v;
                }
            }
        } else {
            foreach (explode(',', (string) $raw) as $v) {
                $v = trim($v, " \t\n\r\0\x0B[]\"'");
                if ($v !== '') {
                    $ids[] = $v;
                }
            }
        }

        return array_values(array_unique($ids));
    }

    /**
     * Build folder hierarchy path from parent repository
     * Example: "course_repository/Central Course Repository of LBSNAA/Foundation Course/FC-89/Class Materials"
     */
    private function buildFolderPath($repository)
    {
        $hierarchyParts = [];
        $current = $repository;
        
        // Traverse up the hierarchy to build path
        while ($current) {
            // Sanitize folder name (remove special characters that are problematic for file systems)
            $folderName = preg_replace('/[^\w\s\-()]/', '', (string) $current->course_repository_name);
            $folderName = trim($folderName);

            if ($folderName !== '') {
                array_unshift($hierarchyParts, $folderName);
            }
            
            // Get parent if exists
            if (!empty($current->parent_type)) {
                $current = CourseRepositoryMaster::find($current->parent_type);
            } else {
                break;
            }
        }

        $pathParts = array_merge(['course_repository'], $hierarchyParts);
        return implode('/', array_filter($pathParts));
    }

    /**
     * User-facing course repository index page
     * GET /course-repository-user
     */
    public function userIndex(Request $request)
    {
        try {
            $filters = $this->getFilters($request);
            $date      = $filters['date'];
            $coursePk  = $filters['course'];
            $subjectPk = $filters['subject'];
            $week      = $filters['week'];
            $facultyPk = $filters['faculty'];

            // Get root repositories (main course categories)
            $query = CourseRepositoryMaster::where('del_folder_status', 1)
                ->whereNull('parent_type')
                ->with(['children', 'documents']);

            // Apply filters if provided
            if ($date || $coursePk || $subjectPk || $week || $facultyPk) {
                // Filter repositories that have documents matching the criteria
                $query->whereHas('documents', function($q) use ($date, $coursePk, $subjectPk, $week, $facultyPk) {
                    $q->where('del_type', 1);

                    if ($coursePk || $subjectPk || $date || $week || $facultyPk) {
                        $q->whereHas('detail', function($detailQuery) use ($date, $coursePk, $subjectPk, $week, $facultyPk) {
                            if ($coursePk) {
                                $detailQuery->where('course_master_pk', $coursePk);
                            }
                            if ($subjectPk) {
                                $detailQuery->where('subject_pk', $subjectPk);
                            }
                            if ($date) {
                                $detailQuery->whereDate('session_date', $date);
                            }
                            if ($week) {
                                $detailQuery->whereRaw('WEEK(session_date, 3) = ?', [$week]);
                            }
                            if ($facultyPk) {
                                $detailQuery->where('author_name', $facultyPk);
                            }
                        });
                    }
                });
            }
            
            $repositories = $query->orderBy('created_date', 'desc')->get();

            return view('admin.course-repository.user.index', array_merge(
                $this->getUserFilterViewData($request),
                [
                    'repositories' => $repositories,
                    'documentCounts' => $this->bulkOwnDocumentCounts($repositories),
                ]
            ));
        } catch (Exception $e) {
            Log::error('Error in course repository user index: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load course repository');
        }
    }

    /**
     * Foundation Course listing page
     */
    public function foundationCourse(Request $request)
    {
        try {
            // Get Foundation Course repositories
            $repositories = CourseRepositoryMaster::where('del_folder_status', 1)
                ->where('course_repository_name', 'like', 'Foundation Course%')
                ->whereNull('parent_type')
                ->with(['children', 'documents'])
                ->orderBy('created_date', 'desc')
                ->get();

            return view('admin.course-repository.user.foundation-course', array_merge(
                $this->getUserFilterViewData($request),
                ['repositories' => $repositories]
            ));
        } catch (Exception $e) {
            Log::error('Error in foundation course: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load foundation course');
        }
    }

    /**
     * Foundation Course detail page (e.g., FC-89)
     */
    public function foundationCourseDetail(Request $request, $courseCode)
    {
        try {
            // Get course repositories for this course code
            $repositories = CourseRepositoryMaster::where('del_folder_status', 1)
                ->where('course_repository_name', 'like', '%' . $courseCode . '%')
                ->with(['children', 'documents'])
                ->orderBy('created_date', 'desc')
                ->get();

            return view('admin.course-repository.user.foundation-course-detail', array_merge(
                $this->getUserFilterViewData($request),
                [
                    'courseCode' => $courseCode,
                    'repositories' => $repositories,
                ]
            ));
        } catch (Exception $e) {
            Log::error('Error in foundation course detail: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load course detail');
        }
    }

    /**
     * Class Material (Subject Wise) page
     */
    public function classMaterialSubjectWise(Request $request, $courseCode)
    {
        try {
            // Get material cards
            $materialCards = CourseRepositoryMaster::where('del_folder_status', 1)
                ->where('course_repository_name', 'like', '%' . $courseCode . '%')
                ->with(['children', 'documents'])
                ->get();

            // Get subjects list
            $subjectsList = SubjectMaster::where('active_inactive', 1)
                ->orderBy('subject_name')
                ->get();

            return view('admin.course-repository.user.class-material-subject-wise', array_merge(
                $this->getUserFilterViewData($request),
                [
                    'courseCode' => $courseCode,
                    'materialCards' => $materialCards,
                    'subjectsList' => $subjectsList,
                ]
            ));
        } catch (Exception $e) {
            Log::error('Error in class material subject wise: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load class materials');
        }
    }

    /**
     * Class Material (Week Wise) page
     */
    public function classMaterialWeekWise(Request $request, $courseCode)
    {
        try {
            // Get material cards
            $materialCards = CourseRepositoryMaster::where('del_folder_status', 1)
                ->where('course_repository_name', 'like', '%' . $courseCode . '%')
                ->with(['children', 'documents'])
                ->get();

            // Generate weeks list (1-52)
            $weeks = [];
            for ($i = 1; $i <= 52; $i++) {
                $weeks[] = [
                    'number' => $i,
                    'label' => 'Week-' . str_pad($i, 2, '0', STR_PAD_LEFT),
                ];
            }

            return view('admin.course-repository.user.class-material-week-wise', array_merge(
                $this->getUserFilterViewData($request),
                [
                    'courseCode' => $courseCode,
                    'materialCards' => $materialCards,
                    'weeks' => $weeks,
                ]
            ));
        } catch (Exception $e) {
            Log::error('Error in class material week wise: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load class materials');
        }
    }

    /**
     * Week detail page
     */
    public function weekDetail(Request $request, $courseCode, $weekNumber)
    {
        try {
            $filters = $this->getFilters($request);

            // Get documents for this week
            $documentsQuery = CourseRepositoryDetail::whereHas('master', function ($query) use ($courseCode) {
                    $query->where('course_repository_name', 'like', '%' . $courseCode . '%');
                })
                ->with(['master', 'documents', 'author', 'subject', 'course', 'topic']);

            if ($this->hasActiveUserFilters($filters)) {
                $documentsQuery->where(function ($query) use ($filters) {
                    $this->applyUserDetailFilters($query, $filters);
                });
            }

            $documents = $documentsQuery->get();

            return view('admin.course-repository.user.week-detail', array_merge(
                $this->getUserFilterViewData($request),
                [
                    'courseCode' => $courseCode,
                    'weekNumber' => $weekNumber,
                    'documents' => $documents,
                ]
            ));
        } catch (Exception $e) {
            Log::error('Error in week detail: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load week details');
        }
    }

    /**
     * Document details (for modal)
     */
    public function documentDetails($documentId)
    {
        try {
            $document = CourseRepositoryDetail::with(['author', 'subject', 'course', 'topic'])
                ->findOrFail($documentId);

            return response()->json([
                'success' => true,
                'document' => [
                    'author' => $document->author ? $document->author->full_name : 'N/A',
                    'subject' => $document->subject ? $document->subject->subject_name : 'N/A',
                    'topic' => $document->topic ? $document->topic->subject_topic : 'N/A',
                    'keyword' => $document->keyword ?? 'N/A',
                ],
            ]);
        } catch (Exception $e) {
            Log::error('Error fetching document details: ' . $e->getMessage());
            return response()->json(['success' => false, 'message' => 'Failed to load document details'], 500);
        }
    }

    /**
     * Document view (PDF viewer)
     */
    public function documentView(Request $request, $documentId)
    {
        try {
            $document = CourseRepositoryDetail::with(['documents', 'author', 'subject'])
                ->findOrFail($documentId);

            // One session can carry several attachments: ?doc= names the one the
            // caller listed, and only a live attachment of this session is shown.
            $live = $document->documents->where('del_type', 1)->sortBy('pk');
            $pdfDocument = $request->filled('doc')
                ? $live->firstWhere('pk', (int) $request->query('doc'))
                : $live->first();
            if (!$pdfDocument) {
                return redirect()->back()->with('error', 'Document not found');
            }

            // Route through the authenticated stream action rather than a /storage URL.
            // The previous asset('storage/…') link was served by the web server before
            // Laravel loaded, so the PDF was readable by anyone holding the link.
            // Still null when the file cannot be found, so the view keeps showing its
            // "PDF document not available" state instead of an iframe that 404s.
            $pdfViewUrl = $this->resolveDocumentLocation($pdfDocument)
                ? route('course-repository.document.stream', ['pk' => $pdfDocument->pk])
                : null;

            return view('admin.course-repository.user.document-view', [
                'document' => $document,
                'pdfDocument' => $pdfDocument,
                // Every file of the session, for the viewer's previous / next and file list.
                'sessionDocuments' => $live->values(),
                'pdfViewUrl' => $pdfViewUrl,
            ]);
        } catch (Exception $e) {
            Log::error('Error viewing document: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load document');
        }
    }

    /**
     * Document video
     */
    public function documentVideo($documentId)
    {
        try {
            $document = CourseRepositoryDetail::with(['documents', 'author'])
                ->findOrFail($documentId);

            return view('admin.course-repository.user.document-video', [
                'document' => $document,
            ]);
        } catch (Exception $e) {
            Log::error('Error loading video: ' . $e->getMessage());
            return redirect()->back()->with('error', 'Failed to load video');
        }
    }

    /**
     * User-facing repository view page
     * GET /course-repository-user/{pk}
     */
    public function userShow(Request $request, $pk)
    {
        try {
            $repository = CourseRepositoryMaster::with([
                'details' => function($query) {
                    $query->with(['documents', 'course', 'subject', 'topic', 'creator']);
                }, 
                'parent',
                'children' => function($query) {
                    $query->with(['documents', 'children' => function($q) {
                        $q->with(['documents', 'children' => function($q2) {
                            $q2->with('documents');
                        }]);
                    }]);
                },
                'documents'
            ])->findOrFail($pk);

            $repository->setRelation('children', $this->orderUserRepositoryChildren($repository->children));

            $documents_count_array = [];
            
            foreach ($repository->children as $child) {
                $documents_count = CourseRepositoryDetail::where(
                    'course_repository_master_pk',
                    $child->pk
                )->count();
                $documents_count_array[$child->pk] = $documents_count;
            }
          
            // Apply filters if provided. Use the SAME filter set + application logic as
            // the rest of the user views (getFilters + applyUserDetailFilters) so every
            // control the filter card offers actually filters here — this inline block
            // previously handled only course/subject/week/date/faculty and silently
            // ignored sector, ministry and search.
            $filters = $this->getFilters($request);

            // Query CourseRepositoryDocument so the view can access $doc->upload_document,
            // $doc->file_title, $doc->detail->course, $doc->public_file_url, etc.
            $documentsQuery = CourseRepositoryDocument::where('del_type', 1)
                ->where(function ($query) use ($pk) {
                    $query->where('course_repository_master_pk', $pk)
                        ->orWhereIn('course_repository_details_pk',
                            CourseRepositoryDetail::where('course_repository_master_pk', $pk)->pluck('pk')
                        );
                })
                ->with(['detail.course', 'detail.subject', 'detail.topic', 'detail.author', 'detail.documents']);

            // Only constrain by detail when a filter is actually set — an unconditional
            // whereHas('detail') would drop documents linked directly to the master
            // (which have no detail row).
            if ($this->hasActiveUserFilters($filters)) {
                $documentsQuery->whereHas('detail', function ($detailQuery) use ($filters) {
                    $this->applyUserDetailFilters($detailQuery, $filters);
                });
            }

            $documents = $documentsQuery
                ->orderBy('pk', 'desc')
                ->get();

            // Resolve each document's actual storage path (handles legacy path-prefix
            // mismatches between DB and disk) so view/download links work, matching
            // the resolution already used by the admin panel's downloadDocument().
            $documents->each(function (CourseRepositoryDocument $doc) {
                $doc->resolved_file_url = $this->resolveDocumentLocation($doc)
                    ? route('course-repository.document.stream', ['pk' => $doc->pk])
                    : null;

                // Legacy imported rows store subject/topic/author foreign keys from the
                // source system rather than local master pks, so the relations below
                // resolve to null. The keyword column was populated at import time as
                // "batch,subject,topic,date,author" — fall back to it in that case.
                $detail = $doc->detail;
                if ($detail) {
                    $keywordParts = array_map('trim', explode(',', (string) $detail->keyword));
                    // course_master_pk itself is sometimes a meaningless numeric id from
                    // the source system rather than a name — prefer the keyword's batch
                    // segment (index 0) when present, same as the fields below.
                    $doc->fallback_course = $detail->course?->course_name ?: ($keywordParts[0] ?? null);
                    $doc->fallback_subject = $detail->subject?->subject_name ?: ($keywordParts[1] ?? null);
                    $doc->fallback_topic = $detail->topic?->subject_topic ?: ($keywordParts[2] ?? null);
                    $doc->fallback_author = $detail->author?->full_name ?: ($keywordParts[4] ?? null);
                }
            });

            // Build ancestor chain for breadcrumb
            $ancestors = [];
            $current = $repository;
            while ($current && $current->parent) {
                array_unshift($ancestors, $current->parent);
                $current = $current->parent;
            }

            return view('admin.course-repository.user.show', array_merge(
                $this->getUserFilterViewData($request),
                [
                    'repository' => $repository,
                    'documents' => $documents,
                    'ancestors' => $ancestors,
                    'documents_count_array' => $documents_count_array,
                    'documentCounts' => $this->bulkOwnDocumentCounts($repository->children),
                ]
            ));
        } catch (Exception $e) {
            Log::error('Error in course repository user show: ' . $e->getMessage());
            return redirect()->route('admin.course-repository.user.index')->with('error', 'Repository not found');
        }
    }

    /**
     * Order a category's sub-categories for the user view:
     *  1. A numbered series (every name ends in a number: FC-89 … FC-101, JCM-24 … JCM-31)
     *     is listed latest first, using a natural sort so FC-101 ranks above FC-99.
     *     Anything else keeps its normal (creation / pk) order.
     *  2. The folder(s) leading to the logged-in Officer Trainee's own course are moved
     *     to the top, keeping the order above for everything else.
     */
    private function orderUserRepositoryChildren($children)
    {
        $children = $children->sortBy('pk')->values();

        $isNumberedSeries = $children->isNotEmpty() && $children->every(
            fn ($child) => preg_match('/\d+\s*$/', (string) $child->course_repository_name) === 1
        );
        if ($isNumberedSeries) {
            $children = $children
                ->sortByDesc('course_repository_name', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();
        }

        $myCourseNames = $this->currentStudentCourseNames();
        if (empty($myCourseNames)) {
            return $children;
        }

        [$mine, $others] = $children->partition(
            fn ($child) => $this->repositoryLeadsToCourse($child, $myCourseNames)
        );

        return $mine->concat($others)->values();
    }

    /**
     * Names (full and short) of the courses the logged-in Officer Trainee is enrolled in.
     * Empty for every other user, so their ordering is unchanged.
     */
    private function currentStudentCourseNames(): array
    {
        static $cache = null;
        if ($cache !== null) {
            return $cache;
        }

        if (! auth()->check() || ! hasRole('Student-OT')) {
            return $cache = [];
        }

        return $cache = DB::table('student_master_course__map as smcm')
            ->join('course_master as cm', 'cm.pk', '=', 'smcm.course_master_pk')
            ->where('smcm.student_master_pk', auth()->user()->user_id)
            ->where('smcm.active_inactive', 1)
            ->get(['cm.course_name', 'cm.couse_short_name'])
            ->flatMap(fn ($c) => [(string) $c->course_name, (string) $c->couse_short_name])
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * True when this folder, or any already-loaded descendant folder, is named after
     * one of the given courses (e.g. folder "FC-101" ↔ course "FC-101 2026"; so the
     * parent "Foundation Course" also counts).
     */
    private function repositoryLeadsToCourse($folder, array $courseNames): bool
    {
        $tokens = preg_split('/[^a-z0-9]+/i', (string) $folder->course_repository_name, -1, PREG_SPLIT_NO_EMPTY);
        if (! empty($tokens)) {
            $pattern = '/(?<![a-z0-9])'
                . implode('[^a-z0-9]*', array_map(fn ($t) => preg_quote($t, '/'), $tokens))
                . '(?![a-z0-9])/i';
            foreach ($courseNames as $name) {
                if (preg_match($pattern, $name) === 1) {
                    return true;
                }
            }
        }

        if ($folder->relationLoaded('children')) {
            foreach ($folder->children as $child) {
                if ($this->repositoryLeadsToCourse($child, $courseNames)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Helper method to get filters from request
     */
    /**
     * Compute total document counts (including all descendant folders) for a set of
     * root repositories in a constant number of queries. Avoids the recursive
     * per-node queries that CourseRepositoryMaster::getTotalDocumentCount() runs,
     * which is too slow when called once per row across a large repository tree.
     */
    /**
     * Own (direct) document count per repository — the documents attached to the
     * node itself, either directly (course_repository_master_pk) or via a detail
     * whose course_repository_master_pk is the node. This is the SAME set the inner
     * "Documents (N)" page lists (CourseRepositoryMaster::getDocumentCount()), NOT a
     * recursive subtree total.
     *
     * The card/list used to show the recursive total, so a category's "N Attachments"
     * counted every document in its sub-categories too — even though the card already
     * shows a separate "N Sub-categories" and those documents are reached by opening
     * the sub-category. Opening the category then revealed only its own documents, so
     * the two numbers disagreed. Counting own documents here makes the card match what
     * the inner page shows.
     *
     * Deduped: a document attached BOTH directly and via a detail of the same node is
     * counted once (a plain direct + via-detail sum double-counts it).
     *
     * @param  iterable  $repositories
     * @return array<int,int>  keyed by repository pk
     */
    private function bulkOwnDocumentCounts($repositories): array
    {
        $pks = collect($repositories)->pluck('pk')->filter()->values();
        if ($pks->isEmpty()) {
            return [];
        }

        $directCounts = CourseRepositoryDocument::where('del_type', 1)
            ->whereIn('course_repository_master_pk', $pks)
            ->selectRaw('course_repository_master_pk as pk, count(*) as cnt')
            ->groupBy('course_repository_master_pk')
            ->pluck('cnt', 'pk');

        // Via-detail documents, EXCLUDING any already counted as direct on the same
        // node, so a document attached both ways isn't counted twice.
        $viaDetailCounts = CourseRepositoryDocument::query()
            ->join('course_repository_details as dt', 'dt.pk', '=', 'course_repository_documents.course_repository_details_pk')
            ->where('course_repository_documents.del_type', 1)
            ->whereIn('dt.course_repository_master_pk', $pks)
            ->where(function ($q) {
                $q->whereNull('course_repository_documents.course_repository_master_pk')
                    ->orWhereColumn('course_repository_documents.course_repository_master_pk', '!=', 'dt.course_repository_master_pk');
            })
            ->selectRaw('dt.course_repository_master_pk as pk, count(*) as cnt')
            ->groupBy('dt.course_repository_master_pk')
            ->pluck('cnt', 'pk');

        $out = [];
        foreach ($pks as $pk) {
            $out[$pk] = (int) ($directCounts[$pk] ?? 0) + (int) ($viaDetailCounts[$pk] ?? 0);
        }

        return $out;
    }

    private function getFilters(Request $request)
    {
        return [
            'date' => $request->query('date'),
            'course' => $request->query('course'),
            'subject' => $request->query('subject'),
            'week' => $request->query('week'),
            'faculty' => $request->query('faculty'),
            'sector' => $request->query('sector'),
            'ministry' => $request->query('ministry'),
            'search' => $request->query('search'),
        ];
    }

    /**
     * Dropdown data and filter state for user-facing course repository views.
     */
    private function getUserFilterViewData(Request $request): array
    {
        $filters = $this->getFilters($request);
        $sectorPk = $filters['sector'] ?? null;

        $ministries = collect();
        if ($sectorPk) {
            $ministries = MinistryMaster::where('sector_master_pk', $sectorPk)
                ->where('status', 1)
                ->orderBy('ministry_name')
                ->get(['pk', 'ministry_name']);
        }

        return [
            'courses' => CourseMaster::where('active_inactive', 1)->orderBy('course_name')->get(),
            'subjects' => SubjectMaster::where('active_inactive', 1)->orderBy('subject_name')->get(),
            'faculties' => FacultyMaster::select('pk', 'full_name')
                ->whereNotNull('full_name')
                ->orderBy('full_name')
                ->get(),
            'sectors' => SectorMaster::active()->get(),
            'ministries' => $ministries,
            'filters' => $filters,
        ];
    }

    private function hasActiveUserFilters(array $filters): bool
    {
        return !empty($filters['date'])
            || !empty($filters['course'])
            || !empty($filters['subject'])
            || !empty($filters['week'])
            || !empty($filters['faculty'])
            || !empty($filters['sector'])
            || !empty($filters['ministry'])
            || !empty($filters['search']);
    }

    /**
     * @param  \Illuminate\Database\Eloquent\Builder  $detailQuery
     */
    private function applyUserDetailFilters($detailQuery, array $filters): void
    {
        if (!empty($filters['course'])) {
            $detailQuery->where('course_master_pk', $filters['course']);
        }
        if (!empty($filters['subject'])) {
            $detailQuery->where('subject_pk', $filters['subject']);
        }
        if (!empty($filters['date'])) {
            $detailQuery->whereDate('session_date', $filters['date']);
        }
        if (!empty($filters['week'])) {
            // ISO week (mode 3) so it matches the "Week N" the picker offers.
            $detailQuery->whereRaw('WEEK(session_date, 3) = ?', [$filters['week']]);
        }
        if (!empty($filters['faculty'])) {
            $detailQuery->where('author_name', $filters['faculty']);
        }
        if (!empty($filters['sector'])) {
            $detailQuery->where('sector_master_pk', $filters['sector']);
        }
        if (!empty($filters['ministry'])) {
            $detailQuery->where('ministry_master_pk', $filters['ministry']);
        }
        if (!empty($filters['search'])) {
            $term = '%' . $filters['search'] . '%';
            $detailQuery->where(function ($q) use ($term) {
                $q->where('keyword', 'like', $term)
                    ->orWhereHas('course', function ($c) use ($term) {
                        $c->where('course_name', 'like', $term);
                    })
                    ->orWhereHas('subject', function ($s) use ($term) {
                        $s->where('subject_name', 'like', $term);
                    })
                    ->orWhereHas('topic', function ($t) use ($term) {
                        $t->where('subject_topic', 'like', $term);
                    })
                    ->orWhereHas('author', function ($a) use ($term) {
                        $a->where('full_name', 'like', $term);
                    });
            });
        }
    }

    /**
     * Universal search across the whole Course Repository (user end).
     *
     * One page that answers "find me anything in here": documents, video sessions and
     * category folders, from a single box, with optional refinements. Everything the
     * query needs lives in App\Support\CourseRepositorySearch — including why it reads
     * the raw text columns instead of the model relations.
     *
     * GET /course-repository-user/search
     */
    public function userSearch(Request $request)
    {
        try {
            $criteria = CourseRepositorySearch::criteria($request);
            $hasQuery = CourseRepositorySearch::hasQuery($criteria);

            $documents = null;
            $documentTotal = 0;
            $categories = null;
            $categoryPreview = collect();
            $categoryCounts = [];
            $categoryTotal = 0;

            if ($hasQuery && ! $criteria['token_limit_exceeded']) {
                if ($criteria['type'] !== CourseRepositorySearch::TYPE_CATEGORIES) {
                    $documents = CourseRepositorySearch::documentQuery($criteria)
                        ->paginate($criteria['per_page'])
                        ->withQueryString();

                    CourseRepositorySearch::decorate($documents);
                    $documentTotal = $documents->total();
                }

                if ($criteria['type'] === CourseRepositorySearch::TYPE_CATEGORIES) {
                    $matches = CourseRepositorySearch::categoryMatches($criteria);
                    $categoryTotal = $matches->count();
                    $categories = CourseRepositorySearch::paginateCollection($matches, $criteria['per_page'])
                        ->withQueryString();
                    $categoryCounts = CourseRepositorySearch::documentCounts(
                        collect($categories->items())->pluck('pk')->all()
                    );
                } elseif ($criteria['type'] === CourseRepositorySearch::TYPE_ALL) {
                    // A preview strip only. Document hits are the answer most of the
                    // time; the Categories tab shows the full list.
                    $matches = CourseRepositorySearch::categoryMatches($criteria);
                    $categoryTotal = $matches->count();
                    $categoryPreview = $matches->take(CourseRepositorySearch::CATEGORY_PREVIEW_LIMIT);
                    $categoryCounts = CourseRepositorySearch::documentCounts(
                        $categoryPreview->pluck('pk')->all()
                    );
                }
            }

            return view('admin.course-repository.user.search', [
                'criteria' => $criteria,
                'tokens' => $criteria['tokens'],
                'hasQuery' => $hasQuery,
                'documents' => $documents,
                'documentTotal' => $documentTotal,
                'categories' => $categories,
                'categoryPreview' => $categoryPreview,
                'categoryCounts' => $categoryCounts,
                'categoryTotal' => $categoryTotal,
                'chips' => CourseRepositorySearch::activeChips($criteria),
                'facets' => CourseRepositorySearch::facets(),
                'folderTrail' => $criteria['folder'] !== null
                    ? CourseRepositorySearch::folderPath($criteria['folder'])
                    : [],
            ]);
        } catch (Exception $e) {
            // Never the message: a QueryException carries the SQL with the user's
            // search in it, newlines and all, which forged log lines (PR #334 F-080).
            Log::error('Course repository universal search failed', ['exception' => get_class($e)]);

            return redirect()
                ->route('admin.course-repository.user.index')
                ->with('error', 'Search is unavailable right now. Please try again.');
        }
    }

    /**
     * Type-ahead suggestions for the universal search box.
     *
     * Suggests the values people actually search by — topic, subject, author, batch,
     * document title — rather than whole result rows, so picking one narrows the
     * search instead of jumping straight to a single file.
     *
     * GET /course-repository-user/search/suggest
     */
    public function userSearchSuggest(Request $request)
    {
        // ?q[] would make the cast below a PHP error, so anything that is not a
        // plain scalar is treated as no term at all.
        $raw = $request->query('q', '');
        $term = is_scalar($raw) ? DataTableSearchHelper::normalizeRaw((string) $raw) : '';

        if (mb_strlen($term) < 2) {
            return response()->json(['suggestions' => []]);
        }

        $like = DataTableSearchHelper::likePattern($term);
        $suggestions = [];
        $seen = [];

        $push = function ($value, string $type) use (&$suggestions, &$seen) {
            $value = trim((string) $value);

            // Bare numbers are legacy ids from the imported system; they mean nothing
            // to a reader and would never be typed as a search.
            if ($value === '' || ctype_digit($value)) {
                return;
            }

            $key = mb_strtolower($type . '|' . $value);
            if (isset($seen[$key])) {
                return;
            }
            $seen[$key] = true;

            $suggestions[] = [
                'label' => Str::limit($value, 90),
                'value' => $value,
                'type' => $type,
            ];
        };

        try {
            $columns = [
                ['topic_pk', 'Topic', 5],
                ['subject_pk', 'Subject', 4],
                ['author_name', 'Author', 4],
                ['course_master_pk', 'Course', 3],
            ];

            // Suggestions follow the same folder rule as the results: nothing filed
            // in a deleted folder, or beneath one, is offered (PR #334 F-013).
            foreach ($columns as [$column, $label, $limit]) {
                if (in_array($column, ['author_name', 'course_master_pk'], true)) {
                    CourseRepositorySearch::displayLabelSuggestions($column, $like, $limit)
                        ->each(fn ($value) => $push($value, $label));
                    continue;
                }

                CourseRepositorySearch::excludeHiddenFolders(DB::table('course_repository_details'), 'course_repository_master_pk')
                    ->whereRaw(CourseRepositorySearch::likeSql($column), [$like])
                    ->whereRaw("{$column} not regexp '^[0-9]+$'")
                    ->distinct()
                    ->orderBy($column)
                    ->limit($limit)
                    ->pluck($column)
                    ->each(fn ($value) => $push($value, $label));
            }

            CourseRepositorySearch::excludeHiddenFolders(
                CourseRepositoryDocument::query()
                    ->from('course_repository_documents as doc')
                    ->leftJoin('course_repository_details as dt', 'dt.pk', '=', 'doc.course_repository_details_pk'),
                'coalesce(dt.course_repository_master_pk, doc.course_repository_master_pk)'
            )
                ->where('doc.del_type', 1)
                ->whereRaw(CourseRepositorySearch::likeSql('doc.file_title'), [$like])
                ->distinct()
                ->orderBy('doc.file_title')
                ->limit(5)
                ->pluck('doc.file_title')
                ->each(fn ($value) => $push($value, 'Document'));

            $hiddenFolders = array_flip(CourseRepositorySearch::hiddenFolderPks());
            foreach (CourseRepositorySearch::folderTree() as $pk => $node) {
                if (count($suggestions) >= 40) {
                    break;
                }
                if (isset($hiddenFolders[$pk])) {
                    continue;
                }
                if (stripos($node['name'], $term) !== false) {
                    $push($node['name'], 'Category');
                }
            }

            return response()->json(['suggestions' => array_slice($suggestions, 0, 12)]);
        } catch (Exception $e) {
            Log::error('Course repository search suggest failed', ['exception' => get_class($e)]);

            return response()->json(['suggestions' => []]);
        }
    }
}
