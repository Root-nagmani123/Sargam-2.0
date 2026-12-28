{{-- COE question paper editor: the faculty's Add Question Paper and Rajbhasha's
     Translate Question Paper. Pick a template or write from scratch; Upload Paper
     posts paper_html to $saveUrl.
     Params: $pageTitle, $paper (summary + template header), $editorHtml (the
     document to start from, or null for a template), $templates, $listUrl,
     $saveUrl, $hiddenUrl (where each cover of the paper is reported, for the
     logs), $watermark (who is writing: stamped over the sheet), $startsFromCopy
     (optional: $editorHtml is someone else's paper, to be changed before upload —
     Rajbhasha's first translation), $setsEditor (optional: the faculty's Add Question
     Paper / Edit & Self-Translate, where sets A, B, C … are made - Figma "Add Question
     Paper"), $paperSets (optional: the paper's saved sets, QuestionPaperService::
     editorSetsFor()), $setsNote (optional: a translation editor's word on the paper's
     sets), $keyEditor (optional, with $setsEditor: an objective paper, written with its
     answer key), $answerKey (optional: the saved key, QuestionPaper::answerKey(); on a
     translation editor it is shown read-only), $keySets (optional: the paper's sets, for a
     translation editor's key), $translationSets (optional, translation editors: the paper's
     sets as editorSetsFor() gives them for the translation; shown as the faculty's set cards,
     locked), $draftUrl (optional: where Save as Draft posts; the faculty's own paper and
     Rajbhasha's Translate), $draft (optional: the saved draft the page opens on, QuestionPaperDrafts;
     its sets / key / HTML are already in $editorHtml, $paperSets / $translationSets and $answerKey),
     $keyViewers (optional, with $keyEditor: the "Who can see your answer Key" ticks, AnswerKeyAccess). Guarded like the viewer: CoePaperGuard. --}}
@extends('admin.layouts.master')

@section('title', $pageTitle)

@push('styles')
{{-- Summernote (lite: no Bootstrap dependency) — same build as the Notice screens. --}}
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/summernote/0.8.18/summernote-lite.min.css">
{{-- COE layer (coe-*); after Summernote so the paper styles win ties. --}}
<link rel="stylesheet"
      href="{{ asset('css/coe-admin.css') }}?v={{ @filemtime(public_path('css/coe-admin.css')) ?: time() }}">
@endpush

@php
    // A new paper starts from the Standard template, ticked; an edit starts from
    // the saved paper, with no template ticked; a draft with the template it had ticked.
    $setsEditor = $setsEditor ?? false;
    $draftUrl = $draftUrl ?? null;   // the faculty's own paper, and Rajbhasha's Translate
    $draft = $draftUrl ? ($draft ?? null) : null;
    $startTemplate = $draft
        ? (array_key_exists((string) ($draft['template'] ?? ''), $templates) ? $draft['template'] : null)
        : (empty($editorHtml) ? array_key_first($templates) : null);
    $startsFromCopy = ($startsFromCopy ?? false) && ! empty($editorHtml);
    // A translation editor shows the paper's sets as the faculty made them, locked (2026-12-17):
    // the same cards, previews and order panel; only the translation is written here.
    $setsLocked = ! $setsEditor && ! empty($translationSets);
    $setsUi = $setsEditor || $setsLocked;
    $paperSets = $setsEditor ? ($paperSets ?? null) : ($translationSets ?? null);
    // Different questions in each set: the editor opens on Set A.
    $editorStart = $paperSets['html'][0] ?? $editorHtml;
    $setsMode = $paperSets['sets']['mode'] ?? \App\Support\COE\PaperSets::SHUFFLED;
    // Answer key (Online / Offline Objective): given here with the paper, or shown read-only
    // beside a translation.
    $keyEditor = $setsEditor && ($keyEditor ?? false);
    $answerKey = $answerKey ?? null;
    // Who can see your answer Key: the ticks the page opens with (AnswerKeyAccess::editorTicks()).
    $keyViewers = $keyViewers ?? [];
    $keyView = ! $setsEditor && ! empty($answerKey);
    $keySets = $keySets ?? null;
@endphp

@section('setup_content')
<div class="container-fluid coe-page coe-qp-add {{ $setsUi ? 'coe-sets coe-qp-add--sets' : '' }}"
     @if ($setsUi) data-mode="{{ $setsMode }}" @endif>
    <x-breadcrum :title="$pageTitle" :showBack="true"
                 :items="['Setup', 'COE', 'Question Paper Management', $pageTitle]" />

    <x-session_message />

    @if (! empty($setsNote))
        <p class="coe-qp-sets-note" role="note"><i class="bi bi-files" aria-hidden="true"></i> {{ $setsNote }}</p>
    @endif
    @if ($draft)
        <p class="coe-qp-sets-note" role="note"><i class="bi bi-floppy" aria-hidden="true"></i>
            Opened on your draft saved on {{ $draft['saved_at'] }}. It is not uploaded yet: Upload Paper sends it.</p>
    @endif

    {{-- The paper being added --}}
    <div class="card rounded-3 mb-3">
        <dl class="card-body coe-qp-summary mb-0">
            <div>
                <dt>Course Name</dt>
                <dd>{{ $paper['course'] }}</dd>
            </div>
            <div>
                <dt>Examination Name</dt>
                {{-- One paper per component (2026-12-07): "Agriculture — Written". --}}
                <dd>{{ $paper['name'] }}{{ ($paper['component'] ?? '-') !== '-' ? ' — '.$paper['component'] : '' }}</dd>
            </div>
            @if (($paper['topic'] ?? '') !== '')
                <div>
                    <dt>Topic</dt>
                    <dd>{{ $paper['topic'] }}</dd>
                </div>
            @endif
            <div>
                <dt>Term Name</dt>
                <dd>{{ $paper['term'] }}</dd>
            </div>
            <div>
                <dt>Total Marks</dt>
                <dd>{{ $paper['max_marks'] }}</dd>
            </div>
        </dl>
    </div>

    {{-- Template (left) and, where sets are made, 1. Configure your sets (right). --}}
    @if ($setsUi)<div class="row g-3 mb-3"><div class="col-xl-4">@endif
    {{-- Template: tick one to start from it; untick to write from scratch. --}}
    <section class="card rounded-3 {{ $setsUi ? 'h-100' : 'mb-3' }}" aria-labelledby="qpaperTplTitle">
        <div class="card-body p-3 p-md-4">
            <h2 class="coe-qp-block-title" id="qpaperTplTitle">Template</h2>
            <p class="coe-qp-block-text">Choose a pre-defined template to speed up your question paper creation.</p>

            <div class="coe-tpl-grid" role="group" aria-labelledby="qpaperTplTitle">
                @foreach ($templates as $key => $template)
                    <div class="coe-tpl-card {{ $startTemplate === $key ? 'is-selected' : '' }}">
                        <div class="coe-tpl-card__head">
                            <div>
                                <h3 class="coe-tpl-card__title" id="qpaperTplName_{{ $key }}">{{ $template['title'] }}</h3>
                                <p class="coe-tpl-card__desc">{{ $template['description'] }}</p>
                            </div>
                            <input type="checkbox" class="form-check-input coe-tpl-card__check"
                                   value="{{ $key }}" data-title="{{ $template['title'] }}"
                                   data-ready="{{ empty($template['ready']) ? 0 : 1 }}"
                                   aria-labelledby="qpaperTplName_{{ $key }}"
                                   @checked($startTemplate === $key)>
                        </div>
                        {{-- A miniature of the template, filled from its <template> below. --}}
                        <div class="coe-tpl-card__preview" aria-hidden="true">
                            <div class="coe-tpl-sheet" data-qpaper-preview="{{ $key }}"></div>
                        </div>
                        <p class="coe-tpl-card__meta">{{ $template['meta'] }}</p>
                    </div>
                @endforeach
            </div>

            @foreach ($templates as $key => $template)
                <template id="qpaperTplHtml_{{ $key }}">
                    @include('admin.coe.faculty_question_paper.templates.'.$key, ['paper' => $paper])
                </template>
            @endforeach
        </div>
    </section>
    @if ($setsUi)
        </div>
        <div class="col-xl-8">
            {{-- 1. Configure your sets: every paper has 2–8 sets, as designed. --}}
            <section class="card rounded-3 h-100" aria-labelledby="setsConfigTitle">
                <div class="card-body p-3 p-md-4">
                    <h2 class="coe-sets__title mb-3" id="setsConfigTitle">1. Configure your sets</h2>
                    @if ($setsLocked)
                        <p class="coe-sets__hint mt-0 mb-3">Set by the faculty: the sets cannot be changed here.</p>
                    @endif

                    <div>
                        <div class="row g-3 mb-4" role="radiogroup" aria-label="How the sets vary">
                            <div class="col-md-6">
                                <label class="coe-sets-mode" for="setsModeShuffled">
                                    <input type="radio" class="form-check-input" name="setsMode" id="setsModeShuffled" value="shuffled" @disabled($setsLocked)
                                           @checked($setsMode === 'shuffled')>
                                    <span>
                                        <span class="coe-sets-mode__title">Same questions, different order</span>
                                        <span class="coe-sets-mode__text">Use one master paper and shuffle questions for each set.</span>
                                    </span>
                                </label>
                            </div>
                            <div class="col-md-6">
                                <label class="coe-sets-mode" for="setsModeIndependent">
                                    <input type="radio" class="form-check-input" name="setsMode" id="setsModeIndependent" value="independent" @disabled($setsLocked)
                                           @checked($setsMode === 'independent')>
                                    <span>
                                        <span class="coe-sets-mode__title">Different questions in each set</span>
                                        <span class="coe-sets-mode__text">Build and edit <span data-sets-letters>A, B, C and D</span> independently.</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <div class="coe-sets-count">
                            <div class="coe-sets-count__group">
                                <span class="coe-sets__label mb-0" id="setsCountLabel">Number of sets</span>
                                <div class="coe-sets-stepper" role="group" aria-labelledby="setsCountLabel">
                                    <button type="button" data-sets-step="-1" aria-label="Remove a set">&minus;</button>
                                    <output id="setsCount" aria-live="polite">4</output>
                                    <button type="button" data-sets-step="1" aria-label="Add a set">+</button>
                                </div>
                            </div>
                            <div class="coe-sets-count__group">
                                <span class="coe-sets__label mb-0">Set labels</span>
                                <div class="coe-sets-chips" id="setsChips"></div>
                            </div>
                        </div>
                        <p class="coe-sets__hint">{{ \App\Support\COE\PaperSets::MIN }}–{{ \App\Support\COE\PaperSets::MAX }} sets per paper</p>

                        {{-- Not shown (tester, 2026-12-18: off the screen for faculty and Rajbhasha, in both
                             modes). Still in the page with their saved values (on by default), so the
                             same-questions sets are made as before. --}}
                        <div class="coe-sets-options d-none" data-only="shuffled" aria-hidden="true">
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="setsShuffle" @disabled($setsLocked) @checked($paperSets['sets']['shuffle'] ?? true)>
                                <label class="form-check-label" for="setsShuffle">Shuffle questions within each section</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="checkbox" id="setsKeepLinked" @disabled($setsLocked) @checked($paperSets['sets']['keep_linked'] ?? true)>
                                <label class="form-check-label" for="setsKeepLinked">Keep linked questions and subparts together</label>
                            </div>
                        </div>
                        @if ($keyEditor)
                            {{-- Who can see your answer Key (Figma, 2026-12-17): only whom the faculty ticks, besides
                                 themselves (App\Support\COE\AnswerKeyAccess). The paper's own flow does not change. --}}
                            <div class="mt-4" role="group" aria-labelledby="keyViewersLabel">
                                <span class="coe-sets__label" id="keyViewersLabel">Who can see your answer Key</span>
                                <div class="coe-sets-options justify-content-start mt-2">
                                    {{-- COE Section ticks name their people from Signature Master (2026-12-21); none: disabled. --}}
                                    @foreach (\App\Support\COE\AnswerKeyAccess::options() as $viewer => $viewerOption)
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="keyViewers" value="{{ $viewer }}"
                                                   id="keyViewer_{{ $viewer }}" @checked(in_array($viewer, $keyViewers, true))
                                                   @disabled($viewerOption['disabled'] && ! in_array($viewer, $keyViewers, true))>
                                            <label class="form-check-label" for="keyViewer_{{ $viewer }}">{{ $viewerOption['label'] }}</label>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            </section>
        </div></div>
    @endif

    <form id="qpaperForm" class="card rounded-3 coe-qp-form" novalidate>
        {{-- Covers the paper while the window is not in use (screen capture tools, Alt+Tab). --}}
        <div class="coe-qp-shield" aria-hidden="true">
            <i class="bi bi-eye-slash" aria-hidden="true"></i>
            <p>The paper is hidden while this window is not in use.<br>Click here to continue.</p>
        </div>
        <div class="card-body p-3 p-md-4">
            @if ($setsUi)
                {{-- One card per set: click to edit it, or (same questions) to preview it. --}}
                <div class="row g-3 mb-3" id="setsCards"></div>
            @endif
            @if ($keyEditor || $keyView)
                {{-- Question Paper | Answer Key (Figma: under the set cards). --}}
                <div class="coe-qp-tabs" role="group" aria-label="Question paper or answer key">
                    <button type="button" class="is-active" data-qp-tab="paper" aria-pressed="true">Question Paper</button>
                    <button type="button" data-qp-tab="key" aria-pressed="false">Answer Key</button>
                </div>
            @endif
            <div class="row g-3">
                <div class="col">
                    <div class="coe-qp-editor" id="qpaperEditorWrap">
                        {{-- Summernote's starting document: the paper being edited (already
                             cleaned by PaperHtmlSanitizer); a new paper gets its template from the script. --}}
                        <div id="qpaperEditor">{!! $editorStart ?? '' !!}</div>
                    </div>
                    @if ($setsUi)
                        {{-- Same questions: Sets B, C … are made from Set A, read-only here. --}}
                        <div class="coe-qp-preview d-none" id="qpaperPreview">
                            <div class="coe-qp-preview__frame">
                                <div class="coe-paper-view coe-qp-preview__sheet" id="qpaperPreviewSheet"></div>
                                <div class="coe-qp-mark" aria-hidden="true"></div>
                            </div>
                        </div>
                    @endif
                    @if ($keyEditor || $keyView)
                        {{-- The answer key as a bubble sheet: the selected set's, clickable (or the
                             faculty's, read-only, on a translation). --}}
                        <div class="coe-paper-view coe-qp-keysheet d-none" id="qpaperKey" aria-live="polite"></div>
                    @endif
                    <p class="coe-dropzone__error d-none" id="qpaperEditorError" role="alert"></p>
                </div>
                @if ($setsUi)
                    <div class="col-xl-4" data-only="shuffled">
                        <aside class="coe-sets-panel" id="setsSide" aria-label="Question order"></aside>
                    </div>
                @endif
            </div>

            <div class="coe-qp-actions">
                @if ($draftUrl)
                    <span class="small text-muted align-self-center me-auto {{ $draft ? '' : 'd-none' }}" id="qpaperDraftStatus" aria-live="polite">{{ $draft ? 'Draft saved on '.$draft['saved_at'] : '' }}</span>
                @endif
                <a href="{{ $listUrl }}" id="qpaperCancel"
                   class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand">Cancel</a>
                @if ($draftUrl)
                    {{-- Save as Draft: every set and the answers so far, kept until Upload Paper (QuestionPaperDrafts). --}}
                    <button type="button" id="qpaperDraft" class="btn coe-btn coe-btn-cancel coe-btn-cancel--brand">Save as Draft</button>
                @endif
                <button type="submit" id="qpaperSubmit" class="btn coe-btn coe-btn-primary" disabled>Upload Paper</button>
            </div>
        </div>
    </form>
</div>
@endsection

@push('scripts')
{{-- Inactivity screen-out: each page that uses this editor names its own key (config/coe.php). --}}
@include('admin.coe.partials.idle_timeout', ['screen' => $idleScreen ?? ''])
<script src="https://cdnjs.cloudflare.com/ajax/libs/summernote/0.8.18/summernote-lite.min.js"></script>
<script src="{{ asset('js/coe-paper-viewer.js') }}?v={{ @filemtime(public_path('js/coe-paper-viewer.js')) ?: time() }}"></script>
@if ($setsUi || $keyView)
<script src="{{ asset('js/coe-paper-sets.js') }}?v={{ @filemtime(public_path('js/coe-paper-sets.js')) ?: time() }}"></script>
@endif
<script>
$(function () {
    'use strict';

    var LIST_URL = @json($listUrl);
    var UPLOAD_URL = @json($saveUrl);
    var HIDDEN_URL = @json($hiddenUrl ?? null);
    var STARTS_FROM_COPY = @json($startsFromCopy);
    var WATERMARK = @json($watermark);
    var BLANK = '<p><br></p>';
    var SETS_EDITOR = @json($setsUi);     // the set cards are shown (Add Question Paper, or a translation editor)
    var SETS_LOCKED = @json($setsLocked); // a translation editor: the sets are the faculty's, not changed here
    var ADD_QUESTIONS = @json($setsEditor); // the faculty's own paper: + Question / − Question (never on a translation)
    var SAVED_SETS = @json($paperSets);
    var DRAFT_URL = @json($draftUrl);   // Save as Draft (the faculty's own paper)
    var DRAFT = @json($draft);          // the draft the page opened on (its sets / key are SAVED_SETS / SAVED_KEY)

    // Upload Paper with the starting document untouched: why that is refused.
    var UNTOUCHED = {
        template: 'Type your questions into the template before uploading the paper.',
        copy: 'Translate the paper before uploading it.'
    };

    var $form = $('#qpaperForm');
    var $submit = $('#qpaperSubmit');
    var $editor = $('#qpaperEditor');
    var $checks = $('.coe-tpl-card__check');
    var current = $checks.filter(':checked').val() || null;   // the ticked template
    var baseline = null;        // the editor's content as last loaded
    var loaded = 'saved';       // what baseline is: 'template' (or a blank page), 'copy' or 'saved'
    var submitting = false;

    function templateHtml(key) { return $('#qpaperTplHtml_' + key).html(); }

    /* ── Template previews: each card shows its template in miniature ── */
    $('[data-qpaper-preview]').each(function () {
        $(this).html(templateHtml($(this).data('qpaper-preview')));
    });

    /* ── Editor toolbar, as designed: Normal ▾ · B I U S · align · lists · link · … ── */

    // Summernote 0.8.18 only offers alignment inside its 'paragraph' dropdown
    // (its justify* names are not toolbar buttons); the design shows four icons.
    function alignButton(command, icon, tooltip) {
        return function (context) {
            var ui = $.summernote.ui;
            return ui.button({
                contents: ui.icon(context.options.icons[icon]),
                tooltip: tooltip,
                container: context.options.container,   // the lite tooltip positions against it
                click: context.createInvokeHandler('editor.' + command)
            }).render();
        };
    }

    // The built-in style button shows a wand icon; the design shows the style's name.
    var STYLES = [
        { value: 'p', title: 'Normal' },
        { value: 'h2', title: 'Title' },
        { value: 'h3', title: 'Heading' },
        { value: 'h4', title: 'Subheading' }
    ];

    function styleButton(context) {
        var ui = $.summernote.ui;
        return ui.buttonGroup([
            ui.button({
                className: 'dropdown-toggle coe-qp-style',
                contents: '<span class="coe-qp-style__label">Normal</span> <span class="note-icon-caret"></span>',
                tooltip: 'Text style',
                container: context.options.container,
                data: { toggle: 'dropdown' }
            }),
            ui.dropdown({
                className: 'dropdown-style',
                items: STYLES,
                template: function (item) { return '<' + item.value + '>' + item.title + '</' + item.value + '>'; },
                click: context.createInvokeHandler('editor.formatBlock')
            })
        ]).render();
    }

    // "…" shows the less-used tools (table, line, undo, redo) — the 'more' group.
    function moreButton(context) {
        var ui = $.summernote.ui;
        return ui.button({
            className: 'coe-qp-more',
            contents: '<i class="bi bi-three-dots" aria-hidden="true"></i>',
            tooltip: 'More',
            container: context.options.container,
            click: function () {
                var open = !context.layoutInfo.toolbar.hasClass('is-more-open');
                context.layoutInfo.toolbar.toggleClass('is-more-open', open);
                $(this).attr('aria-expanded', open ? 'true' : 'false');
            }
        }).render();
    }

    // + Question / − Question: see editQuestion().
    function questionButton(add) {
        return function (context) {
            var ui = $.summernote.ui;
            return ui.button({
                className: 'coe-qp-qbtn',
                contents: '<i class="bi bi-' + (add ? 'plus' : 'dash') + '-lg" aria-hidden="true"></i> Question',
                tooltip: add ? 'Add a question below the one the cursor is in (or press Enter on an empty last line of a question)' : 'Remove the question the cursor is in',
                container: context.options.container,
                click: function () { editQuestion(add); }
            }).render();
        };
    }

    // The element the cursor was last in, inside the sheet (a toolbar click may take the selection).
    var lastCaret = null;
    function editableEl() { return $editor.next('.note-editor').find('.note-editable')[0]; }
    function rememberCaret() {
        var sel = window.getSelection(), root = editableEl();
        if (sel && sel.anchorNode && root && root.contains(sel.anchorNode)) {
            lastCaret = sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentNode;
        }
    }
    function caretEl() {
        rememberCaret();
        var root = editableEl();
        return lastCaret && root && root.contains(lastCaret) ? lastCaret : null;
    }

    // Keeps "Normal ▾" naming the block the caret is in.
    function syncStyleLabel() {
        var sel = window.getSelection();
        var $editable = $editor.next('.note-editor').find('.note-editable');
        if (!sel || !sel.anchorNode || !$.contains($editable[0], sel.anchorNode)) { return; }
        var tag = ($(sel.anchorNode).closest('p, h2, h3, h4', $editable[0]).prop('tagName') || 'P').toLowerCase();
        var style = STYLES.filter(function (s) { return s.value === tag; })[0] || STYLES[0];
        $('.coe-qp-style__label').text(style.title);
    }

    var TOOLBAR = [
        ['style', ['qpStyle']],
        ['font', ['bold', 'italic', 'underline', 'strikethrough']],
        ['para', ['qpAlignLeft', 'qpAlignCenter', 'qpAlignRight', 'qpAlignJustify']],
        ['list', ['ol', 'ul']],
        ['insert', ['link']],
        ['more', ['table', 'hr', 'undo', 'redo']],
        ['toggle', ['qpMore']]
    ];
    if (ADD_QUESTIONS) { TOOLBAR.splice(5, 0, ['question', ['qpAddQuestion', 'qpRemoveQuestion']]); }

    $editor.summernote({
        minHeight: 520,
        disableResizeEditor: true,
        buttons: {
            qpStyle: styleButton,
            qpAlignLeft: alignButton('justifyLeft', 'alignLeft', 'Align left'),
            qpAlignCenter: alignButton('justifyCenter', 'alignCenter', 'Align center'),
            qpAlignRight: alignButton('justifyRight', 'alignRight', 'Align right'),
            qpAlignJustify: alignButton('justifyFull', 'alignJustify', 'Justify'),
            qpMore: moreButton,
            qpAddQuestion: questionButton(true),
            qpRemoveQuestion: questionButton(false)
        },
        toolbar: TOOLBAR,
        callbacks: {
            onChange: function () { $('#qpaperEditorError').addClass('d-none'); followUndo(); refresh(); renderSoon(); },
            onKeydown: function (e) { if (ADD_QUESTIONS) { enterAddsQuestion(e); } },
            onKeyup: function () { syncStyleLabel(); rememberCaret(); },
            onMouseup: function () { syncStyleLabel(); rememberCaret(); }
        }
    });

    /* ── Guarded like the viewer: name stamped over the sheet, covered while the
       window is not in use, no save / print / source keys, copy stays in the paper ── */
    var $editing = $editor.next('.note-editor').find('.note-editing-area');
    $('<div class="coe-qp-mark" aria-hidden="true"></div>')
        .css('background-image', CoePaperGuard.watermark(WATERMARK))
        .appendTo($editing);
    $('#qpaperPreview .coe-qp-mark').css('background-image', CoePaperGuard.watermark(WATERMARK));
    document.body.classList.add(CoePaperGuard.NO_PRINT);

    // Each cover is reported once (blur and visibilitychange both fire on Alt+Tab).
    var shielded = false;
    function shield(on, reason) {
        if (on && !shielded && reason && HIDDEN_URL) { CoePaperGuard.report(HIDDEN_URL, reason); }
        shielded = on;
        $form.toggleClass('is-shielded', on);
    }
    CoePaperGuard.guard({ active: function () { return true; }, shield: shield, copyKeys: true });
    $form.find('.coe-qp-shield').on('click', function () { shield(false); });
    CoePaperGuard.keepClipboard($editing.find('.note-editable')[0], function (html) {
        $editor.summernote('pasteHTML', html);
    });

    function code() { return $editor.summernote('code'); }

    function editorText() {
        return $('<div>').html(code()).text().replace(/\s+/g, ' ').trim();
    }

    // The editor has changed since a template / the saved paper was loaded.
    function isEdited() { return code() !== baseline; }

    // Switching templates would lose work: the user's own edits, or a paper.
    function wouldLoseWork() { return editorText() !== '' && (isEdited() || loaded !== 'template'); }

    function load(html, kind) {
        $editor.summernote('code', html);
        baseline = code();                      // as Summernote normalised it
        loaded = kind;
        refresh();
    }

    /* Upload Paper is live once the paper has some text. */
    function refresh() {
        $submit.prop('disabled', editorText() === '');
    }

    /* ── Template cards: one ticked at most; none = write from scratch ── */
    function syncCards() {
        $checks.prop('checked', false);
        if (current) { $checks.filter('[value="' + current + '"]').prop('checked', true); }
        $checks.each(function () { $(this).closest('.coe-tpl-card').toggleClass('is-selected', this.checked); });
    }

    function confirmLoss(title, text, confirmText) {
        return Swal.fire({
            icon: 'warning',
            title: title,
            text: text,
            showCancelButton: true,
            confirmButtonText: confirmText,
            cancelButtonText: 'Keep my paper'
        }).then(function (r) { return r.isConfirmed; });
    }

    function pick(key, title) {
        // A template goes into the set being edited; a preview (Sets B … of the same questions) is Set A's.
        if (SETS_EDITOR && isPreview()) { openSet(0); }
        var apply = function () {
            current = key;
            syncCards();
            load(key ? templateHtml(key) : BLANK, 'template');
        };
        syncCards();                            // until confirmed, the old choice stays ticked
        if (!wouldLoseWork()) { apply(); return; }
        (key
            ? confirmLoss('Use the ' + title + ' template?', 'Your paper in the editor will be replaced by this template.', 'Use Template')
            : confirmLoss('Start from a blank page?', 'Your paper in the editor will be cleared.', 'Clear')
        ).then(function (ok) { if (ok) { apply(); } });
    }

    $checks.on('change', function () {
        pick(this.checked ? this.value : null, $(this).data('title'));
    });

    // The whole card toggles its checkbox.
    $('.coe-tpl-card').on('click', function (e) {
        if (!$(e.target).is('.coe-tpl-card__check')) { $(this).find('.coe-tpl-card__check').trigger('click'); }
    });

    // Start: the ticked template for a new paper; the saved paper for an edit
    // (or, for a first translation, the faculty's paper to translate).
    // A draft opens as it was saved: a set still the template as loaded stays "not written".
    if (DRAFT) { load(code(), (DRAFT.pristine && DRAFT.pristine[0]) || 'saved'); }
    else if (current) { load(templateHtml(current), 'template'); } else { load(code(), STARTS_FROM_COPY ? 'copy' : 'saved'); }

    /* ── Sets A, B, C … (Add Question Paper / Edit & Self-Translate; Figma "Add Question Paper") ──
       Always 2–8 sets (Figma has no single-paper switch). Same questions: the editor holds Set A, the master;
       Sets B … are previews of it in their own order (S.orders, CoePaperSets). Different
       questions: each set is its own paper, edited in turn (S.html / S.base / S.kind keep
       the sets not in the editor). */
    var CPS = window.CoePaperSets;
    var MIN_SETS = {{ \App\Support\COE\PaperSets::MIN }}, MAX_SETS = {{ \App\Support\COE\PaperSets::MAX }};
    var $page = $editor.closest('.coe-qp-add');
    var S = {
        mode: SAVED_SETS ? SAVED_SETS.sets.mode : 'shuffled',
        count: SAVED_SETS ? SAVED_SETS.sets.count : 4,
        shuffle: SAVED_SETS ? !!SAVED_SETS.sets.shuffle : true,
        keepLinked: SAVED_SETS ? !!SAVED_SETS.sets.keep_linked : true,
        orders: (SAVED_SETS && SAVED_SETS.sets.orders) || {},
        seed: Math.floor(Math.random() * 1000000000),
        selected: 0,
        html: [code()], base: [baseline], kind: [loaded],
        inEditor: 0,            // the set the editor holds (a preview leaves Set A there); -1 = none yet
        changed: false          // the sets' settings changed since the page opened
    };
    if (SAVED_SETS && SAVED_SETS.html) {
        // Rajbhasha's first translation starts from the faculty's sets: each must be changed (as Set A).
        for (var k = 1; k < SAVED_SETS.html.length; k++) {
            S.html[k] = SAVED_SETS.html[k]; S.base[k] = null;
            S.kind[k] = DRAFT ? ((DRAFT.pristine && DRAFT.pristine[k]) || 'saved') : (STARTS_FROM_COPY ? 'copy' : 'saved');
        }
    }
    // Orders saved for more sets than the paper has are not kept.
    if (Array.isArray(S.orders)) { S.orders = {}; }

    /* ── Answer key (objective papers: Online / Offline Objective; Figma "Answer Key") ──
       KEY_EDITOR: the faculty marks the right option (A–D) of each numbered question, per set
       (same questions: Set A's answers, which every set follows in its own order). KEY_VIEW: a
       translation editor shows the faculty's key with the translated questions, read-only.
       App\Support\COE\AnswerKey checks, stores and shows it: keep the two in step. An answer
       is kept by its question's table and number ("0-3"), so it stays put while the text changes. */
    var KEY_EDITOR = @json($keyEditor);
    var KEY_VIEW = @json($keyView);
    var SAVED_KEY = @json($answerKey);
    var KEY_SETS = @json($keySets);
    var KEY_TITLE = @json(\App\Support\COE\AnswerKey::TITLE);
    var K = { tab: 'paper', ans: [], changed: false };

    function qKey(q) { return q.table + '-' + q.no; }

    // Who can see your answer Key: the ticked groups (App\Support\COE\AnswerKeyAccess::VIEWERS keys).
    function keyViewers() {
        return $('input[name="keyViewers"]:checked').map(function () { return this.value; }).get();
    }
    $('input[name="keyViewers"]').on('change', function () { K.changed = true; });

    if (KEY_EDITOR && SAVED_KEY) {
        for (var ks = 0; ks < (S.mode === 'shuffled' ? 1 : S.count); ks++) {
            var savedSet = SAVED_KEY[letterOf(ks)] || [];
            K.ans[ks] = {};
            CPS.questions(S.html[ks] || '').forEach(function (q, i) {
                if (savedSet[i]) { K.ans[ks][qKey(q)] = savedSet[i]; }
            });
        }
    }

    function letterOf(k) { return CPS ? CPS.letter(k) : 'ABCDEFGH'.charAt(k); }
    function andList(items) {
        return items.length < 2 ? items.join('') : items.slice(0, -1).join(', ') + ' and ' + items[items.length - 1];
    }
    function esc(v) {
        return String(v).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function textOf(html) { return $('<div>').html(html || '').text().replace(/\s+/g, ' ').trim(); }

    // Same questions, a set other than A picked: the editor is hidden and the set is shown read-only.
    function isPreview() { return !!S && SETS_EDITOR && S.mode === 'shuffled' && S.selected > 0; }

    // The editor's set back into S (its content, as loaded, and from what).
    function stash() {
        var k = S.inEditor;
        if (k < 0) { return; }
        S.html[k] = code(); S.base[k] = baseline; S.kind[k] = loaded;
    }
    function htmlOf(k) { return k === S.inEditor ? code() : S.html[k]; }
    function baseOf(k) { return k === S.inEditor ? baseline : S.base[k]; }
    function kindOf(k) { return k === S.inEditor ? loaded : S.kind[k]; }
    function edited(k) { var b = baseOf(k); return b !== null && b !== undefined && htmlOf(k) !== b; }

    // Written and not a template left as it was (the OMR sheet is complete as loaded).
    function written(k) {
        var html = htmlOf(k);
        if (textOf(html) === '') { return false; }
        var kind = kindOf(k), b = baseOf(k);
        var untouched = UNTOUCHED[kind] && (b === null || b === undefined || html === b);
        var readyTpl = kind === 'template' && current && $checks.filter('[value="' + current + '"]').data('ready') === 1;
        return !untouched || readyTpl;
    }
    function isReady(k) { return written(S.mode === 'shuffled' ? 0 : k); }

    /* Set k's numbered questions and their answers; keys[i] = where answers[i] is kept ([set, qKey]). */
    function keyOf(k) {
        var qs, keys;
        if (S.mode === 'shuffled') {
            var master = CPS.questions(htmlOf(0));
            var built = CPS.build(htmlOf(0), k ? S.orders[letterOf(k)] : null, S.keepLinked);
            qs = CPS.questions(built.html);
            keys = built.map.map(function (m) { return [0, master[m.index] ? qKey(master[m.index]) : null]; });
        } else {
            qs = CPS.questions(htmlOf(k));
            keys = qs.map(function (q) { return [k, qKey(q)]; });
        }
        var answers = keys.map(function (kk) { return (kk[1] && K.ans[kk[0]] && K.ans[kk[0]][kk[1]]) || null; });
        return { qs: qs, answers: answers, keys: keys };
    }
    // Every numbered question of set k has its answer (always, on a paper that takes no key).
    function keyComplete(k) {
        if (!KEY_EDITOR) { return true; }
        var ko = keyOf(S.mode === 'shuffled' ? 0 : k);
        return ko.qs.length > 0 && ko.answers.every(Boolean);
    }

    // A new set (different questions) starts from the ticked template, else the first one.
    function newSet(k) {
        // No template ticked (a saved paper or a draft reopened): the first template (Standard), never an empty page.
        S.html[k] = templateHtml(current || @json(array_key_first($templates)));
        S.base[k] = null;               // set to the editor's version of it when first opened
        S.kind[k] = 'template';
    }
    function ensureSets() {
        if (S.mode !== 'independent') { return; }
        for (var k = 1; k < S.count; k++) { if (S.html[k] === undefined) { newSet(k); } }
    }
    // Removes Sets `from` … (call stash() first: the editor is then nobody's until openSet()).
    function dropSets(from) {
        S.html.length = S.base.length = S.kind.length = Math.max(from, 1);
        S.inEditor = -1;
    }
    // Sets from `from` on that hold work of their own.
    function workIn(from) {
        var out = [];
        for (var k = Math.max(from, 1); k < S.html.length; k++) {
            if (S.html[k] !== undefined && (edited(k) || S.kind[k] === 'saved')) { out.push(letterOf(k)); }
        }
        return out;
    }

    // Shows set k: into the editor, or (same questions, B …) as a preview with Set A in the editor.
    function openSet(k) {
        stash();
        S.selected = k;
        var target = isPreview() ? 0 : k;
        if (target !== S.inEditor) {
            $editor.summernote('code', S.html[target]);
            if (S.base[target] === null || S.base[target] === undefined) { S.html[target] = code(); S.base[target] = S.html[target]; }
            baseline = S.base[target];
            loaded = S.kind[target];
            S.inEditor = target;
            refresh();
        }
        render();
    }

    // Same questions: each set's order, kept while it fits Set A, drawn again when it no longer does.
    function counts() { return CPS.groupCounts(htmlOf(0), S.keepLinked); }
    function ensureOrders() {
        if (S.mode !== 'shuffled') { return; }
        S.orders = S.shuffle ? CPS.orders(counts(), S.count, S.orders, S.seed) : {};
    }

    function card(k) {
        var sel = k === S.selected, ready = isReady(k) && keyComplete(k);
        var st = CPS.stats(htmlOf(S.mode === 'shuffled' ? 0 : k));
        var line = st.questions ? st.questions + ' questions  •  ' + st.marks + ' marks' : 'No numbered questions yet';
        var note = '';
        if (S.mode === 'shuffled') {
            note = k === 0 ? 'Master Paper' : (sel ? 'Selected preview' : (S.shuffle ? 'Unique question order' : 'Master order'));
        } else if (sel) {
            note = 'Selected preview';
        }
        return '<div class="col-sm-6 col-xl-3">' +
            '<button type="button" class="coe-sets-card' + (sel ? ' is-selected' : '') + '" data-set="' + k + '" aria-pressed="' + sel + '">' +
            '<span class="coe-sets-card__head"><span class="coe-sets-card__name">Set ' + letterOf(k) + '</span>' +
            '<span class="coe-sets-badge ' + (ready ? 'is-ready">Ready' : 'is-draft">Pending') + '</span></span>' +
            '<span class="coe-sets-card__line">' + line + '</span>' +
            (note ? '<span class="coe-sets-card__note">' + note + '</span>' : '') + '</button></div>';
    }

    function renderSide() {
        var L = letterOf(S.selected), master = htmlOf(0);
        var built = CPS.build(master, S.selected ? S.orders[L] : null, S.keepLinked);
        var tables = counts().length, others = [];
        for (var o = 1; o < S.count; o++) { others.push(letterOf(o)); }
        var sections = [];
        for (var t = 0; t < tables; t++) { sections.push('Section ' + letterOf(t)); }
        var st = CPS.stats(master);
        $('#setsSide').html(
            '<h3 class="coe-sets-panel__subtitle">Question order</h3>' +
            '<p class="coe-sets__text mt-1">Track each question back to the master.</p>' +
            (built.map.length
                ? '<table class="coe-sets-map"><thead><tr><th scope="col">Set ' + L + '</th><th scope="col">Master paper</th></tr></thead><tbody>' +
                    built.map.map(function (m) { return '<tr><td>Question ' + m.set + '</td><td>Question ' + m.master + '</td></tr>'; }).join('') +
                    '</tbody></table>'
                : '<p class="coe-sets__text mt-3">No numbered questions yet. Questions are shuffled inside the template\'s question tables.</p>') +
            '<div class="coe-sets-guide"><strong>What stays the same</strong><ul>' +
                '<li>All ' + (st.questions || '') + ' questions and their marks</li>' +
                (sections.length ? '<li>' + esc(andList(sections)) + ' boundaries</li>' : '') +
                (S.keepLinked ? '<li>Linked questions and subparts</li>' : '') +
                '<li>Paper header and instructions</li>' +
            '</ul></div>' +
            '<p class="coe-sets-foot">Regenerating changes the order in ' + andList(others) + '. Set A keeps the master order.</p>'
        );
        return built;
    }

    function render() {
        if (!SETS_EDITOR) { return; }
        $page.attr('data-mode', S.mode);
        var letters = [];
        for (var i = 0; i < S.count; i++) { letters.push(letterOf(i)); }
        $('#setsCount').text(S.count);
        $('[data-sets-step="-1"]').prop('disabled', SETS_LOCKED || S.count <= MIN_SETS);
        $('[data-sets-step="1"]').prop('disabled', SETS_LOCKED || S.count >= MAX_SETS);
        $('#setsChips').html(letters.map(function (l, n) {
            return '<span class="coe-sets-chip">' + l + (n === 0 ? ' (Master Paper)' : '') + '</span>';
        }).join(''));
        $('[data-sets-letters]').text(andList(letters));
        $('.coe-sets-mode').each(function () { $(this).toggleClass('is-selected', $(this).find('input').prop('checked')); });

        var preview = isPreview(), keyTab = K.tab === 'key';
        $('#qpaperEditorWrap').toggleClass('d-none', preview || keyTab);
        $('#qpaperPreview').toggleClass('d-none', !preview || keyTab);
        $('#qpaperKey').toggleClass('d-none', !keyTab);
        ensureOrders();
        var html = '';
        for (var k = 0; k < S.count; k++) { html += card(k); }
        $('#setsCards').html(html);

        if (S.mode === 'shuffled') {
            var built = renderSide();
            if (preview) {
                $('#qpaperPreviewSheet').html(built.html);
            }
        }
        renderKey();
    }

    /* The Answer Key tab: the selected set's sheet to mark (KEY_EDITOR), or every set's, read-only (KEY_VIEW). */
    function renderKey() {
        if (!(KEY_EDITOR || KEY_VIEW) || K.tab !== 'key') { return; }
        var html = '';
        if (KEY_EDITOR) {
            var k = S.selected, ko = keyOf(k), L = letterOf(k);
            var done = ko.answers.filter(Boolean).length;
            html = '<p class="coe-qp-keysheet__note">' + (ko.qs.length
                ? 'Set ' + L + ': click the right option of each question (' + done + ' of ' + ko.qs.length + ' marked).' +
                    (S.mode === 'shuffled' && k > 0 ? ' These are Set A\'s answers in this set\'s order: a change here changes every set.' : '')
                : 'Set ' + L + ' has no numbered questions yet. Write the questions in the template\'s question tables to give the answer key.') + '</p>';
            if (ko.qs.length) { html += CPS.keySheet(ko.qs, ko.answers, true); }
        } else {
            html = '<p class="coe-qp-keysheet__note">The faculty\'s answer key, shown with the questions as translated here. It cannot be changed here: keep every numbered question so it still fits.</p>';
            keyViewParts().forEach(function (p) {
                if (KEY_SETS && KEY_SETS.count > 1 && !SETS_EDITOR) { html += '<p class="coe-paper-set__label">Set ' + p.L + ' / सेट ' + p.L + '</p>'; }
                if (p.qs.length !== p.want) {
                    html += '<p class="coe-dropzone__error">' + (KEY_SETS && KEY_SETS.count > 1 ? 'Set ' + p.L + ': the' : 'The') +
                        ' translation has ' + p.qs.length + ' numbered questions and the answer key ' + p.want + '. Keep every question, or the translation cannot be saved.</p>';
                }
                html += CPS.keySheet(p.qs, p.answers, false);
            });
        }
        $('#qpaperKey').html('<div class="coe-paper-key"><h2 class="coe-paper-key__title">' + esc(KEY_TITLE) + '</h2>' + html + '</div>');
    }

    /* A translation editor's key: each set of the paper in the editor, with the faculty's answers. */
    function keyViewParts() {
        var doc = code(), parts = [], mode = KEY_SETS ? KEY_SETS.mode : null, A = SAVED_KEY.A || [];
        // With the set cards: the selected set only, from the sets in the page.
        if (SETS_EDITOR) {
            var k = S.selected, L = letterOf(k);
            if (S.mode === 'shuffled') {
                var bs = CPS.build(htmlOf(0), k ? S.orders[L] : null, S.keepLinked);
                return [{ L: L, qs: CPS.questions(bs.html), want: A.length, answers: bs.map.map(function (m) { return A[m.index] || null; }) }];
            }
            var own = SAVED_KEY[L] || [];
            return [{ L: L, qs: CPS.questions(htmlOf(k)), answers: own, want: own.length }];
        }
        if (mode === 'shuffled') {
            for (var s = 0; s < KEY_SETS.count; s++) {
                var b = CPS.build(doc, s ? (KEY_SETS.orders || {})[letterOf(s)] : null, KEY_SETS.keep_linked !== false);
                parts.push({ L: letterOf(s), qs: CPS.questions(b.html), want: A.length,
                    answers: b.map.map(function (m) { return A[m.index] || null; }) });
            }
        } else if (mode === 'independent') {
            CPS.split(doc).forEach(function (h, s) {
                var mine = SAVED_KEY[letterOf(s)] || [];
                parts.push({ L: letterOf(s), qs: CPS.questions(h), answers: mine, want: mine.length });
            });
        } else {
            parts.push({ L: 'A', qs: CPS.questions(doc), answers: A, want: A.length });
        }
        return parts;
    }

    function showTab(tab) {
        K.tab = tab;
        $('[data-qp-tab]').each(function () {
            var on = $(this).data('qp-tab') === tab;
            $(this).toggleClass('is-active', on).attr('aria-pressed', on ? 'true' : 'false');
        });
        if (SETS_EDITOR) { render(); return; }
        $('#qpaperEditorWrap').toggleClass('d-none', tab === 'key');
        $('#qpaperKey').toggleClass('d-none', tab !== 'key');
        renderKey();
    }

    $('[data-qp-tab]').on('click', function () { showTab($(this).data('qp-tab')); });

    // A bubble: that question's answer (for every set, on the same questions).
    $('#qpaperKey').on('click', 'button.coe-key-opt', function () {
        if (!KEY_EDITOR) { return; }
        var i = Number($(this).data('q')), opt = String($(this).data('opt'));
        var kk = keyOf(S.selected).keys[i];
        if (!kk || !kk[1]) { return; }
        K.ans[kk[0]] = K.ans[kk[0]] || {};
        K.ans[kk[0]][kk[1]] = opt;
        K.changed = true;
        render();
        $('#qpaperKey [data-q="' + i + '"][data-opt="' + opt + '"]').trigger('focus');
    });

    /* ── + Question / − Question (the faculty's own paper, 2026-12-17) ──
       Adds a question below the one the cursor is in, or removes that question with its subparts;
       CoePaperSets numbers every question again and the section heading follows the count. The
       answers move with their questions (an answer is kept by table + number, so each one is
       moved to its question's new number), also when the change is undone / redone (K.ops: the
       paper before and after, and how the numbers moved). The answer key and the set cards follow
       on the change, as for any edit. */
    K.ops = [];

    // The sheet's numbered rows with the key of their answer ("0-3"), as CoePaperSets.questions() reads them.
    function keyedRows(root) {
        var out = [];
        root.querySelectorAll('table.coe-paper-questions').forEach(function (table, t) {
            Array.prototype.forEach.call(table.rows, function (row) {
                var no = CPS.numberOf(row);
                if (no !== null) { out.push({ row: row, key: t + '-' + no }); }
            });
        });
        return out;
    }
    // answers moved by `map` (old key → new key), and the answers it has no place for.
    function moveAnswers(ans, map) {
        var out = {}, rest = {};
        Object.keys(ans || {}).forEach(function (key) {
            if (map[key]) { out[map[key]] = ans[key]; } else { rest[key] = ans[key]; }
        });
        return { out: out, rest: rest };
    }
    function withAnswers(extra, ans) { return $.extend({}, extra || {}, ans); }

    // Undo / Redo of a + / − Question: the answers go back to the numbers of the paper shown.
    function followUndo() {
        if (!K || !K.ops || !K.ops.length) { return; }
        var html = code();
        for (var i = K.ops.length - 1; i >= 0; i--) {
            var op = K.ops[i], moved;
            if (op.k !== S.inEditor || op.after === null) { continue; }
            if (op.done && html === op.before) {
                moved = moveAnswers(K.ans[op.k], op.back);
                K.ans[op.k] = withAnswers(op.lost, moved.out);
                op.gained = moved.rest; op.done = false;
                return;
            }
            if (!op.done && html === op.after) {
                moved = moveAnswers(K.ans[op.k], op.fwd);
                K.ans[op.k] = withAnswers(op.gained, moved.out);
                op.lost = moved.rest; op.done = true;
                return;
            }
        }
    }

    /*
     * Enter adds the next question (2026-12-21, tester: adding was not smooth). In a question's text
     * cell, Enter gives a new line as before; Enter again on that empty line (anywhere in the
     * question, e.g. above the Hindi placeholder line) drops the empty line and adds a question below,
     * as + Question does (like a list in Word). Shift+Enter, an Enter on a line with text, and every
     * other cell keep the plain Enter. Faculty's own paper only (ADD_QUESTIONS), never on a translation.
     */
    function enterAddsQuestion(e) {
        if (e.keyCode !== 13 || e.shiftKey || e.ctrlKey || e.metaKey || e.altKey) { return; }
        if (!CPS || isPreview() || K.tab === 'key') { return; }
        var sel = window.getSelection(), root = editableEl();
        if (!sel || !sel.rangeCount || !sel.isCollapsed || !root || !root.contains(sel.anchorNode)) { return; }
        var el = sel.anchorNode.nodeType === 1 ? sel.anchorNode : sel.anchorNode.parentNode;
        var cell = el.closest('td'), row = cell && cell.parentNode;
        if (!row || !row.closest('table.coe-paper-questions') || !root.contains(row) || row.cells[1] !== cell) { return; }
        var caret = sel.getRangeAt(0), after = document.createRange(), before = document.createRange();
        after.setStart(caret.endContainer, caret.endOffset);
        after.setEnd(cell, cell.childNodes.length);
        before.setStart(cell, 0);
        before.setEnd(caret.startContainer, caret.startOffset);
        // Only on an empty line: nothing before the cursor on it, nothing after it on it.
        if (!/\n[ \u00a0]*$/.test(linesOf(before.cloneContents()))) { return; }
        if (!/^[ \u00a0]*(\n|$)/.test(linesOf(after.cloneContents()))) { return; }
        if (CPS.addQuestion(root, cell, true).error) { return; }
        e.preventDefault();
        dropEmptyLine(cell, caret);
        trimEmptyEnd(cell);
        editQuestion(true, cell);
    }

    // The text of a piece of the sheet with its line breaks (<br>, a new paragraph) as "\n". White
    // space in the HTML itself (the template's indentation, its own line ends) is one space, as shown.
    function linesOf(node) {
        var out = '';
        Array.prototype.forEach.call(node.childNodes, function (c) {
            if (c.nodeType === 3) { out += c.nodeValue.replace(/[ \t\r\n]+/g, ' '); return; }
            if (c.nodeType !== 1) { return; }
            if (c.nodeName === 'BR') { out += '\n'; return; }
            if (/^(P|DIV|LI|H[1-6])$/.test(c.nodeName)) { out += '\n'; }
            out += linesOf(c);
        });
        return out;
    }

    // Drops the empty line the cursor is on: its empty paragraph, else the line break after it
    // (the line is only that break), else the one before it.
    function dropEmptyLine(cell, caret) {
        var node = caret.startContainer, el = node.nodeType === 1 ? node : node.parentNode;
        var block = el.closest('p, div');
        if (block && block !== cell && cell.contains(block) && !block.textContent.replace(/[\s\u00a0]+/g, '') && !block.querySelector('img, table')) {
            block.parentNode.removeChild(block);
            return;
        }
        var next = node.nodeType === 1 ? node.childNodes[caret.startOffset] : (caret.startOffset >= node.nodeValue.length ? node.nextSibling : null);
        while (next && next.nodeType === 3 && !next.nodeValue.replace(/[\s\u00a0]+/g, '')) { next = next.nextSibling; }
        if (next && next.nodeName === 'BR') { next.parentNode.removeChild(next); return; }
        var prev = node.nodeType === 1 ? node.childNodes[caret.startOffset - 1] : (caret.startOffset === 0 ? node.previousSibling : null);
        while (prev && prev.nodeType === 3 && !prev.nodeValue.replace(/[\s\u00a0]+/g, '')) { prev = prev.previousSibling; }
        if (prev && prev.nodeName === 'BR') { prev.parentNode.removeChild(prev); }
    }

    // Drops the empty lines at the end of a question's cell.
    function trimEmptyEnd(box) {
        for (var n = box.lastChild; n; n = box.lastChild) {
            var blank = n.nodeType === 3 ? !n.nodeValue.replace(/[\s\u00a0]+/g, '')
                : n.nodeType === 1 && (n.nodeName === 'BR' || (/^(P|DIV)$/.test(n.nodeName)
                    && !n.textContent.replace(/[\s\u00a0]+/g, '') && !n.querySelector('img, table')));
            if (!blank) { break; }
            box.removeChild(n);
        }
        if (n && n.nodeType === 1 && /^(P|DIV)$/.test(n.nodeName)) { trimEmptyEnd(n); }
        if (!box.childNodes.length) { box.appendChild(document.createElement('br')); }
    }

    function editQuestion(add, target) {
        if (!ADD_QUESTIONS || !CPS || isPreview() || K.tab === 'key') { return; }
        var root = editableEl(), at = target || caretEl();
        var check = add ? CPS.addQuestion(root, at, true) : CPS.removeQuestion(root, at, true);
        if (check.error) {
            Swal.fire({ icon: 'info', title: add ? 'Add a question' : 'Remove a question', text: check.error });
            return;
        }
        var apply = function () {
            var k = S.inEditor < 0 ? 0 : S.inEditor;     // the set in the editor (same questions: Set A)
            $editor.summernote('editor.afterCommand', true);   // the paper as it was, for Undo
            var before = keyedRows(root), html = code();
            var res = add ? CPS.addQuestion(root, at) : CPS.removeQuestion(root, at);
            if (res.error) { return; }
            var after = keyedRows(root), afterRows = after.map(function (a) { return a.row; });
            var fwd = {}, back = {};
            before.forEach(function (b) {
                var n = afterRows.indexOf(b.row);
                if (n >= 0) { fwd[b.key] = after[n].key; back[after[n].key] = b.key; }
            });
            var moved = moveAnswers(K.ans[k], fwd);
            K.ans[k] = moved.out;
            if (KEY_EDITOR) { K.changed = true; }
            var op = { k: k, before: html, after: null, fwd: fwd, back: back, lost: moved.rest, gained: {}, done: true };
            K.ops.push(op);
            $editor.summernote('editor.afterCommand');          // for Redo; the change redraws the cards and key
            op.after = code();
            if (res.row) {
                // The cursor into the new question, to type over its placeholder.
                var cell = res.row.cells[1] || res.row.cells[0], range = document.createRange(), sel = window.getSelection();
                var first = cell.firstChild;
                if (first && first.nodeType === 3 && /^\s*Type question \d+ here\.\s*$/.test(first.nodeValue)) {
                    range.selectNodeContents(first);                 // typing replaces the placeholder
                } else {
                    range.selectNodeContents(cell);
                    range.collapse(true);
                }
                sel.removeAllRanges();
                sel.addRange(range);
                lastCaret = cell;
                res.row.scrollIntoView({ block: 'nearest' });
            }
        };
        if (add) { apply(); return; }
        Swal.fire({
            icon: 'warning',
            title: 'Remove Question ' + check.no + '?',
            text: 'Its text' + (KEY_EDITOR ? ' and its answer in the answer key' : '') +
                ' will be removed, and the questions after it numbered again.',
            showCancelButton: true,
            confirmButtonText: 'Remove',
            cancelButtonText: 'Keep it'
        }).then(function (r) { if (r.isConfirmed) { apply(); } });
    }

    /* The key to upload: { key } (JSON, set letter => options) or { error, set }. */
    function keyPayload() {
        var out = {}, n = S.mode === 'shuffled' ? 1 : S.count;
        for (var k = 0; k < n; k++) {
            var ko = keyOf(k), L = letterOf(k);
            if (!ko.qs.length) {
                return { error: 'Write the questions in the template\'s question tables to give the answer key (Set ' + L + ' has none).', set: k };
            }
            for (var i = 0; i < ko.qs.length; i++) {
                if (!ko.answers[i]) { return { error: 'Mark the answer of Question ' + ko.qs[i].no + ' in Set ' + L + ' in the answer key.', set: k }; }
            }
            out[L] = ko.answers;
        }
        return { key: JSON.stringify(out) };
    }

    var renderTimer = null;
    function renderSoon() {
        if (!SETS_EDITOR || !S) { return; }
        clearTimeout(renderTimer);
        renderTimer = setTimeout(render, 300);
    }

    function confirmDrop(letters, title) {
        if (!letters.length) { return Promise.resolve(true); }
        return Swal.fire({
            icon: 'warning',
            title: title,
            text: 'The questions written in ' + (letters.length === 1 ? 'Set ' : 'Sets ') + andList(letters) + ' will be removed.',
            showCancelButton: true,
            confirmButtonText: 'Remove',
            cancelButtonText: 'Keep them'
        }).then(function (r) { return r.isConfirmed; });
    }

    if (SETS_EDITOR) {
        $('input[name="setsMode"]').on('change', function () {
            var mode = this.value;
            var apply = function () {
                stash();
                if (mode === 'shuffled') { dropSets(1); }
                S.mode = mode; S.changed = true;
                ensureSets();
                openSet(Math.min(S.selected, S.count - 1));
            };
            if (mode === 'shuffled') {
                confirmDrop(workIn(1), 'Use the same questions in every set?').then(function (ok) {
                    if (ok) { apply(); } else { $('#setsModeIndependent').prop('checked', true); render(); }
                });
                return;
            }
            apply();
        });

        $page.on('click', '[data-sets-step]', function () {
            var n = S.count + Number($(this).data('sets-step'));
            if (n < MIN_SETS || n > MAX_SETS) { return; }
            var apply = function () {
                stash();
                S.count = n; S.changed = true;
                if (S.mode === 'independent' && n < S.html.length) { dropSets(n); }
                ensureSets();
                openSet(Math.min(S.selected, n - 1));
            };
            if (n < S.count && S.mode === 'independent') {
                confirmDrop(workIn(n), 'Remove Set ' + letterOf(n) + '?').then(function (ok) { if (ok) { apply(); } });
                return;
            }
            apply();
        });

        $('#setsShuffle').on('change', function () { S.shuffle = this.checked; S.changed = true; render(); });
        $('#setsKeepLinked').on('change', function () { S.keepLinked = this.checked; S.orders = {}; S.changed = true; render(); });
        $page.on('click', '[data-set]', function () { openSet(Number($(this).data('set'))); });

        ensureSets();
        render();
    }

    // Anything not uploaded: the editor's set, another set, or the sets' settings.
    function anyEdited() {
        // Nothing changed since Save as Draft: nothing is lost by leaving.
        if (draftSig !== null && JSON.stringify(draftPayload()) === draftSig) { return false; }
        if (isEdited()) { return true; }
        if (!SETS_EDITOR) { return false; }
        if (S.changed || K.changed) { return true; }
        for (var k = 0; k < S.html.length; k++) { if (S.html[k] !== undefined && edited(k)) { return true; } }
        return false;
    }

    /* ── Leaving with unsaved work ── */
    window.addEventListener('beforeunload', function (e) {
        if (!submitting && anyEdited()) { e.preventDefault(); e.returnValue = ''; }
    });
    // Signed out for inactivity: the session is gone, so no "leave page?" prompt in front of sign-in.
    document.addEventListener('coe-idle:signed-out', function () { submitting = true; });

    /* ── Save as Draft (the faculty's own paper, 2026-12-17) ──
       Everything as it stands, half done or not: every set, the sets' settings, the answers
       marked so far (null = not yet) and which sets are still the template as loaded. None of
       Upload Paper's checks; the server keeps it for this faculty until Upload Paper. */
    var draftSig = null;        // what the last Save as Draft sent: leaving after it loses nothing
    var savingDraft = false;

    function draftPayload() {
        stash();
        // The sets' orders are the page's own only where the sets are made (not a locked translation).
        if (SETS_EDITOR && !SETS_LOCKED) { ensureOrders(); }
        var n = S.mode === 'shuffled' ? 1 : S.count, orders = {}, pristine = [], key = {};
        for (var o = 1; o < S.count; o++) { if (S.orders[letterOf(o)]) { orders[letterOf(o)] = S.orders[letterOf(o)]; } }
        for (var k = 0; k < n; k++) {
            // Still the template / the faculty's copy as loaded: reopens as not written (Pending).
            pristine.push(UNTOUCHED[kindOf(k)] && !edited(k) ? kindOf(k) : null);
            if (KEY_EDITOR) { key[letterOf(k)] = keyOf(k).answers; }
        }
        var data = {
            paper_html: S.html[0],
            sets: JSON.stringify({ mode: S.mode, count: S.count, shuffle: S.shuffle, keep_linked: S.keepLinked, orders: orders }),
            template: current || '',
            pristine: JSON.stringify(pristine)
        };
        if (S.mode !== 'shuffled') { data.set_html = S.html.slice(1, S.count); }
        if (KEY_EDITOR) { data.answer_key = JSON.stringify(key); data.key_viewers = JSON.stringify(keyViewers()); }
        return data;
    }

    // Saves the draft; resolves true once it is kept.
    function saveDraft() {
        if (!DRAFT_URL || savingDraft || submitting) { return $.Deferred().resolve(false).promise(); }
        var data = draftPayload(), sig = JSON.stringify(data), $btn = $('#qpaperDraft');
        savingDraft = true;
        $btn.prop('disabled', true);
        return $.ajax({
            url: DRAFT_URL,
            method: 'POST',
            data: data,
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        }).then(function (res) {
            draftSig = sig;
            $('#qpaperDraftStatus').text('Draft saved on ' + ((res && res.saved_at) || '')).removeClass('d-none');
            return true;
        }, function (xhr) {
            var r = xhr.responseJSON || {};
            var firstError = r.errors && Object.keys(r.errors).length ? r.errors[Object.keys(r.errors)[0]][0] : null;
            Swal.fire({ icon: 'error', title: 'Error', text: firstError || r.message || 'Could not save the draft.' });
            return $.Deferred().resolve(false).promise();
        }).always(function () {
            savingDraft = false;
            $btn.prop('disabled', false);
        });
    }

    $('#qpaperDraft').on('click', function () {
        saveDraft().then(function (ok) {
            if (ok) {
                Swal.fire({ icon: 'success', title: 'Draft saved', text: 'It opens here again until you upload the paper.', timer: 2500, showConfirmButton: false });
            }
        });
    });

    $('#qpaperCancel').on('click', function (e) {
        if (!anyEdited()) { return; }
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: 'Discard this question paper?',
            text: 'Your changes in the editor will be lost.' + (DRAFT_URL ? ' Save them as a draft to carry on later.' : ''),
            showCancelButton: true,
            showDenyButton: !!DRAFT_URL,
            confirmButtonText: 'Discard',
            denyButtonText: 'Save as Draft & Leave',
            cancelButtonText: 'Keep editing'
        }).then(function (r) {
            if (r.isConfirmed) { submitting = true; window.location.href = LIST_URL; return; }
            if (r.isDenied) {
                saveDraft().then(function (ok) {
                    if (ok) { submitting = true; window.location.href = LIST_URL; }
                });
            }
        });
    });

    /* ── Submit ──────────────────────────────────────────────────────────────
       POST paper_html; the server cleans it. Back to the list only once the
       paper is stored. */
    function showError(text) {
        $('#qpaperEditorError').text(text).removeClass('d-none');
    }

    /* The sets to upload, or why not: { data } or { error, set } (the set to show). */
    function setsPayload() {
        stash();
        if (S.mode === 'shuffled') {
            ensureOrders();
            var orders = {};
            for (var k = 1; k < S.count; k++) { if (S.orders[letterOf(k)]) { orders[letterOf(k)] = S.orders[letterOf(k)]; } }
            // A translation is Set A's only: Sets B … are built from it.
            if (SETS_LOCKED) { return { data: { paper_html: S.html[0] } }; }
            return { data: { paper_html: S.html[0], sets: JSON.stringify({ mode: 'shuffled', count: S.count, shuffle: S.shuffle, keep_linked: S.keepLinked, orders: orders }) } };
        }
        for (var i = 0; i < S.count; i++) {
            if (!isReady(i)) {
                return { error: (SETS_LOCKED ? 'Translate Set ' : 'Write Set ') + letterOf(i) + ' before uploading the paper: each set has its own questions.', set: i };
            }
        }
        // A translation: every set, stored together again by the server.
        if (SETS_LOCKED) { return { data: { paper_html: S.html[0], set_html: S.html.slice(1, S.count) } }; }
        return { data: {
            paper_html: S.html[0],
            sets: JSON.stringify({ mode: 'independent', count: S.count }),
            set_html: S.html.slice(1, S.count)
        } };
    }

    $form.on('submit', function (e) {
        e.preventDefault();
        if (submitting) { return; }

        var payload = { data: { paper_html: code() } };
        if (SETS_EDITOR) {
            if (isPreview()) { openSet(0); }
            payload = setsPayload();
            if (payload.error) {
                if (payload.set !== S.selected) { openSet(payload.set); }
                showError(payload.error);
                return;
            }
            if (KEY_EDITOR) {
                var kp = keyPayload();
                if (kp.error) {
                    if (kp.set !== S.selected) { openSet(kp.set); }
                    showTab('key');
                    showError(kp.error);
                    return;
                }
                payload.data.answer_key = kp.key;
                payload.data.key_viewers = JSON.stringify(keyViewers());
            }
        }

        if (editorText() === '') {
            showError(SETS_EDITOR ? (SETS_LOCKED ? 'Translate Set ' : 'Write Set ') + letterOf(S.selected) + ' before uploading the paper.' : 'Write the question paper before uploading it.');
            return;
        }
        // A ready template (the OMR sheet) is complete as loaded.
        var ready = loaded === 'template' && current && $checks.filter('[value="' + current + '"]').data('ready') === 1;
        if (UNTOUCHED[loaded] && !isEdited() && !ready) {
            showError(UNTOUCHED[loaded]);
            return;
        }

        submitting = true;
        $submit.prop('disabled', true);

        $.ajax({
            url: UPLOAD_URL,
            method: 'POST',
            data: payload.data,
            headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' }
        }).done(function (res) {
            // A save may name the next page (Edit & Self-Translate goes on to Edit Translated Paper).
            Swal.fire({ icon: 'success', title: 'Success', text: (res && res.message) || 'Question paper uploaded.' })
                .then(function () { window.location.href = (res && res.redirect) || LIST_URL; });
        }).fail(function (xhr) {
            submitting = false;
            refresh();
            var r = xhr.responseJSON || {};
            var firstError = r.errors && Object.keys(r.errors).length ? r.errors[Object.keys(r.errors)[0]][0] : null;
            Swal.fire({ icon: 'error', title: 'Error', text: firstError || r.message || 'Could not upload the question paper.' });
        });
    });
});
</script>
@endpush
