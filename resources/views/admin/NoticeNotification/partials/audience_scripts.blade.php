{{--
    Drives the cascading target-audience picker in audience_fields.blade.php.

    Expects $audiencePreset (see the create / edit views) — the selection to
    restore on load, which is the saved notice when editing and old() input after
    a failed validation. Without it every dropdown would reset to blank whenever
    the form bounced back with errors.
--}}
<script>
(function () {
    var ROUTES = {
        courses: @json(route('admin.notice.getCourses')),
        groupTypes: @json(route('admin.notice.getGroupTypes')),
        students: @json(route('admin.notice.getStudents')),
        employees: @json(route('admin.notice.getEmployees'))
    };

    var MODE_ALL = @json(\App\Models\NoticeNotification::MODE_ALL);
    var MODE_GROUP = @json(\App\Models\NoticeNotification::MODE_GROUP);
    var MODE_INDIVIDUAL = @json(\App\Models\NoticeNotification::MODE_INDIVIDUAL);

    var preset = @json($audiencePreset);

    // Consumed once. After the first load the user's own clicks drive the form,
    // so a later cascade must not silently re-apply a stale saved selection.
    var presetPending = true;

    // One checkbox per target audience; a notice may go to several at once.
    var $target = $('#targetAudience input[type="checkbox"]');
    var $otBox = $('#otAudienceBox');
    var $staffBox = $('#staffAudienceBox');
    var $course = $('#courseSelect');
    var $otScopeBox = $('#otScopeBox');
    var $otScope = $('#otScopeSelect');
    var $groupBox = $('#otGroupBox');
    var $group = $('#otGroupSelect');
    var $studentBox = $('#studentBox');
    var $student = $('#studentSelect');
    var $previewBox = $('#otGroupPreviewBox');
    var $department = $('#departmentSelect');
    var $staffScopeBox = $('#staffScopeBox');
    var $staffScope = $('#staffScopeSelect');
    var $employeeBox = $('#employeeBox');
    var $employee = $('#employeeSelect');

    var choicesByEl = {};

    // A list still loading, or one that failed, posts as "none selected", and no
    // course means "every course": saving then widened a targeted notice to every
    // Officer Trainee (PR #334 F-071). Saving waits for every list, and stays
    // refused after a failure until the page is reloaded.
    var $form = $course.closest('form');
    var $submit = $form.find('[type="submit"]');
    var $loadStatus = $('#audienceLoadStatus');
    var loading = 0;
    var loadFailed = false;

    function syncSaveState() {
        var blocked = loading > 0 || loadFailed;

        $submit.prop('disabled', blocked);
        $loadStatus
            .toggleClass('d-none', !blocked)
            .toggleClass('alert alert-danger small py-2 px-3 mb-0', loadFailed)
            .toggleClass('form-text text-muted small', blocked && !loadFailed)
            .text(loadFailed
                ? 'The audience lists could not be loaded, so this notice cannot be saved safely. Reload the page and try again.'
                : (blocked ? 'Loading the audience lists…' : ''));
    }

    function track(request) {
        loading++;
        syncSaveState();

        return request
            .fail(function () { loadFailed = true; })
            .always(function () {
                loading--;
                syncSaveState();
            });
    }

    $form.on('submit', function (event) {
        if (loading > 0 || loadFailed) {
            event.preventDefault();
            syncSaveState();
        }
    });

    // {pk, label} lists backing the two selects whose options do not change with
    // the cascade. Courses arrive by AJAX once; departments are rendered by the
    // server, so they are read out of the DOM before Choices takes the element
    // over (after that the original <option>s are Choices' own bookkeeping).
    var courseItems = null;
    var departmentItems = $department.find('option').map(function () {
        return { pk: this.value, label: $(this).text() };
    }).get();

    var COUNT_BADGES = {
        courseSelect: '#courseCount',
        otGroupSelect: '#otGroupCount',
        studentSelect: '#studentCount',
        departmentSelect: '#departmentCount',
        employeeSelect: '#employeeCount'
    };

    function isOfficerTrainee(value) {
        return String(value).toLowerCase().indexOf('office trainee') !== -1;
    }

    function isStaffFaculty(value) {
        return String(value).toLowerCase().indexOf('staff/faculty') !== -1;
    }

    function asStrings(list) {
        return (list || []).map(String);
    }

    /* ---------------- multi-select helpers ---------------- */

    function multiSelect($el) {
        var id = $el.attr('id');

        if (typeof Choices === 'undefined') {
            return null;
        }

        if (!choicesByEl[id]) {
            choicesByEl[id] = new Choices($el[0], {
                // Labels are names from the database: render them as text, never
                // HTML, whatever a future version's default is (PR #334 F-030).
                allowHTML: false,
                removeItemButton: true,
                shouldSort: false,
                searchEnabled: true,
                searchResultLimit: 100,
                renderChoiceLimit: -1,
                itemSelectText: '',
                placeholder: true,
                placeholderValue: 'Search and select...',
                noChoicesText: 'No records found'
            });
        }

        return choicesByEl[id];
    }

    /**
     * Replace a multi-select's options and re-check `selected`.
     *
     * Values are compared as strings: the preset arrives from JSON as numbers on
     * a fresh edit but as strings after a validation bounce.
     *
     * A selected value the list no longer offers (an employee who moved
     * department, a deactivated trainee or group) is kept as a placeholder, as
     * loadCourses() does: dropping it removed that recipient from the notice on
     * the next save, even a title-only edit (PR #334 F-044).
     *
     * `dropUnlisted` drops them instead: after a course change an unlisted
     * trainee or group is one from another course (PR #334 F-087).
     */
    function fillMultiSelect($el, items, selected, dropUnlisted) {
        var picked = asStrings(selected);
        var instance = multiSelect($el);
        var known = items.map(function (item) { return String(item.pk); });

        if (dropUnlisted) {
            picked = picked.filter(function (pk) { return known.indexOf(pk) !== -1; });
        }

        items = items.concat(picked.filter(function (pk) {
            return known.indexOf(pk) === -1;
        }).map(function (pk) {
            return { pk: pk, label: 'Saved selection #' + pk + ' (no longer listed)' };
        }));

        if (instance) {
            instance.clearStore();
            instance.setChoices(items.map(function (item) {
                return {
                    value: String(item.pk),
                    label: item.label,
                    selected: picked.indexOf(String(item.pk)) !== -1
                };
            }), 'value', 'label', true);
        } else {
            $el.empty();
            items.forEach(function (item) {
                $el.append(
                    $('<option></option>')
                        .val(String(item.pk))
                        .text(item.label)
                        .prop('selected', picked.indexOf(String(item.pk)) !== -1)
                );
            });
        }

        refreshCount($el);
    }

    function selectedValues($el) {
        return asStrings($el.val() || []);
    }

    function refreshCount($el) {
        var badge = COUNT_BADGES[$el.attr('id')];
        if (badge) {
            $(badge).text(selectedValues($el).length + ' selected');
        }
    }

    function setAllOptions($el, selected) {
        var instance = choicesByEl[$el.attr('id')];

        if (instance) {
            if (selected) {
                instance.setChoiceByValue($el.find('option').map(function () {
                    return this.value;
                }).get());
            } else {
                instance.removeActiveItems();
            }
        } else {
            $el.find('option').prop('selected', selected);
        }

        refreshCount($el);
        $el.trigger('change');
    }

    function clearMultiSelect($el) {
        var instance = choicesByEl[$el.attr('id')];

        if (instance) {
            instance.clearStore();
        } else {
            $el.empty();
        }

        refreshCount($el);
    }

    function renderPreview(items) {
        var $preview = $('#otGroupPreview');
        $('#otGroupPreviewCount').text(items.length);
        $preview.empty();

        if (!items.length) {
            $preview.append($('<span class="text-muted small"></span>').text('No Officer Trainees mapped to the selected group(s).'));
            return;
        }

        items.forEach(function (item) {
            $preview.append($('<span class="audience-chip"></span>').text(item.label));
        });
    }

    /* ---------------- data loading ---------------- */

    function loadCourses(done) {
        if (courseItems) {
            done(courseItems);
            return;
        }

        // `include` keeps the notice's saved courses in the list even once they
        // have ended — without it they would silently drop out of the selection
        // the next time the notice was saved.
        var params = {};
        var saved = asStrings(preset.course_master_pks || []);

        if (saved.length) {
            params.include = saved;
        }

        track($.getJSON(ROUTES.courses, params, function (res) {
            courseItems = (res.data || []).map(function (course) {
                return { pk: String(course.pk), label: course.course_name };
            });

            // Anything the endpoint still could not offer gets a placeholder, so
            // the saved selection survives a re-save instead of vanishing.
            var known = courseItems.map(function (item) { return item.pk; });
            saved.forEach(function (pk) {
                if (known.indexOf(pk) === -1) {
                    courseItems.push({ pk: pk, label: 'Course #' + pk + ' (not listed)' });
                }
            });

            done(courseItems);
        }));
    }

    function loadGroupTypes(courseIds, selected, dropUnlisted, done) {
        if (!courseIds.length) {
            clearMultiSelect($group);
            if (done) { done(); }
            return;
        }

        track($.getJSON(ROUTES.groupTypes, { course_master_pks: courseIds }, function (res) {
            fillMultiSelect($group, res.data || [], selected, dropUnlisted);
            if (done) { done(); }
        }));
    }

    function loadStudents(courseIds, groupIds, selected, mode, dropUnlisted) {
        if (!courseIds.length) {
            return;
        }

        var params = { course_master_pks: courseIds };

        if (groupIds && groupIds.length) {
            params.group_type_map_pks = groupIds;
        }

        track($.getJSON(ROUTES.students, params, function (res) {
            var items = res.data || [];

            if (mode === 'preview') {
                renderPreview(items);
            } else {
                fillMultiSelect($student, items, selected, dropUnlisted);
            }
        }));
    }

    function loadEmployees(departmentIds, selected) {
        if (!departmentIds.length) {
            return;
        }

        track($.getJSON(ROUTES.employees, { department_master_pks: departmentIds }, function (res) {
            fillMultiSelect($employee, res.data || [], selected);
        }));
    }

    /* ---------------- cascade ---------------- */

    function applyOtScope(presetGroups, presetStudents, dropUnlisted) {
        var courseIds = selectedValues($course);
        var scope = String($otScope.val() || MODE_ALL);

        $groupBox.addClass('d-none');
        $studentBox.addClass('d-none');
        $previewBox.addClass('d-none');

        if (!courseIds.length) {
            clearMultiSelect($group);
            clearMultiSelect($student);
            return;
        }

        if (scope === MODE_GROUP) {
            $groupBox.removeClass('d-none');
            clearMultiSelect($student);

            loadGroupTypes(courseIds, presetGroups || [], dropUnlisted, function () {
                var groupIds = selectedValues($group);

                if (groupIds.length) {
                    $previewBox.removeClass('d-none');
                    loadStudents(courseIds, groupIds, [], 'preview');
                }
            });
            return;
        }

        clearMultiSelect($group);

        if (scope === MODE_INDIVIDUAL) {
            $studentBox.removeClass('d-none');
            loadStudents(courseIds, null, presetStudents || [], 'individual', dropUnlisted);
            return;
        }

        clearMultiSelect($student);
    }

    function applyCourseSelection(presetScope, presetGroups, presetStudents, dropUnlisted) {
        var courseIds = selectedValues($course);

        if (!courseIds.length) {
            // Hide, but keep Recipients and the picked trainees or groups: resetting to
            // All here meant re-adding the course saved a personal notice for the whole
            // course (PR #334 F-083).
            $otScopeBox.addClass('d-none');
            $groupBox.addClass('d-none');
            $studentBox.addClass('d-none');
            $previewBox.addClass('d-none');
            return;
        }

        $otScopeBox.removeClass('d-none');

        if (presetScope) {
            $otScope.val(String(presetScope));
        }

        applyOtScope(presetGroups, presetStudents, dropUnlisted);
    }

    function applyStaffScope(selected) {
        var departmentIds = selectedValues($department);

        if (!departmentIds.length) {
            // Hide, but keep Recipients and the named staff, as applyCourseSelection()
            // does: resetting to All here meant re-adding the department saved a
            // personal notice for the whole department (PR #334 F-088).
            $staffScopeBox.addClass('d-none');
            $employeeBox.addClass('d-none');
            return;
        }

        $staffScopeBox.removeClass('d-none');

        if (String($staffScope.val()) === MODE_INDIVIDUAL) {
            $employeeBox.removeClass('d-none');
            loadEmployees(departmentIds, selected || []);
        } else {
            $employeeBox.addClass('d-none');
            clearMultiSelect($employee);
        }
    }

    /** The ticked audiences, joined as the server stores them. */
    function targetValue() {
        return $target.filter(':checked').map(function () { return this.value; }).get().join(', ');
    }

    // Each side is filled when it opens and reset when it closes; one that stays
    // open keeps its picks while the other audience is ticked or unticked.
    function applyTargetAudience() {
        var value = targetValue();
        var usePreset = presetPending;
        presetPending = false;

        if (isOfficerTrainee(value)) {
            if (usePreset || $otBox.hasClass('d-none')) {
                $otBox.removeClass('d-none');

                loadCourses(function (items) {
                    fillMultiSelect($course, items, usePreset ? preset.course_master_pks : []);

                    applyCourseSelection(
                        usePreset ? preset.ot_scope : null,
                        usePreset ? preset.group_type_map_pks : [],
                        usePreset ? preset.student_pks : []
                    );
                });
            }
        } else {
            $otBox.addClass('d-none');
            setAllOptions($course, false);
            $otScope.val(MODE_ALL);
            $otScopeBox.addClass('d-none');
            $groupBox.addClass('d-none');
            $studentBox.addClass('d-none');
            $previewBox.addClass('d-none');
            clearMultiSelect($group);
            clearMultiSelect($student);
        }

        if (isStaffFaculty(value)) {
            if (usePreset || $staffBox.hasClass('d-none')) {
                $staffBox.removeClass('d-none');

                fillMultiSelect($department, departmentItems, usePreset ? (preset.department_master_pks || []) : []);

                if (usePreset && preset.staff_scope) {
                    $staffScope.val(String(preset.staff_scope));
                }

                applyStaffScope(usePreset ? preset.employee_pks : []);
            }
            return;
        }

        $staffBox.addClass('d-none');
        setAllOptions($department, false);
        $staffScope.val(MODE_ALL);
        $staffScopeBox.addClass('d-none');
        $employeeBox.addClass('d-none');
        clearMultiSelect($employee);
    }

    /* ---------------- wiring ---------------- */

    $target.on('change', function () {
        // "All" already covers everyone, so it cannot be ticked with another audience.
        if (this.checked) {
            $target.not(this).filter(this.value === 'All' ? '*' : '[value="All"]').prop('checked', false);
        }

        applyTargetAudience();
    });
    $course.on('change', function () {
        refreshCount($course);
        applyCourseSelection(null, selectedValues($group), selectedValues($student), true);
    });
    $otScope.on('change', function () { applyOtScope([], []); });
    $group.on('change', function () {
        refreshCount($group);

        var courseIds = selectedValues($course);
        var groupIds = selectedValues($group);

        if (groupIds.length) {
            $previewBox.removeClass('d-none');
            loadStudents(courseIds, groupIds, [], 'preview');
        } else {
            $previewBox.addClass('d-none');
        }
    });
    $department.on('change', function () {
        refreshCount($department);
        // Keep Recipients and the named staff: resetting to All here turned a
        // personal notice into one for whole departments on save (PR #334 F-079).
        applyStaffScope(selectedValues($employee));
    });
    $staffScope.on('change', function () { applyStaffScope([]); });

    $(document).on('change', '#studentSelect, #employeeSelect', function () {
        refreshCount($(this));
    });

    $(document).on('click', '.js-audience-select-all', function () {
        setAllOptions($('#' + $(this).data('target')), true);
    });

    $(document).on('click', '.js-audience-clear', function () {
        setAllOptions($('#' + $(this).data('target')), false);
    });

    // A saved notice holds "Office trainee, Staff/Faculty"; old() after a bounce is the posted list.
    if (preset.target_audience) {
        var presetTargets = Array.isArray(preset.target_audience)
            ? preset.target_audience.map(String)
            : String(preset.target_audience).split(', ');

        $target.each(function () {
            this.checked = presetTargets.indexOf(this.value) !== -1;
        });
    }

    applyTargetAudience();
})();
</script>
