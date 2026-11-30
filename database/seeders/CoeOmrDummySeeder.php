<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * Dummy OMR data in the OMR app's `exams` + `sheets` tables (dev / testing only, never
 * run on production, where the OMR app writes these tables itself).
 *
 * One exam linked to component row 159 (exams.drive_component_map_id) = drive 415
 * "test1", subject Climate, component Written (max 100) on the dev database, and five
 * verified sheets of it. Roll numbers, OT codes and names are real Sargam OTs from roll
 * number allocation 1 (course TEST-PHASE-III-MEMO/NOTICE/DISCIPLINE, batch 2026), so the
 * sheets match coe_roll_numbers.roll_number. The scores show on Result Entry once that
 * row's Evaluation Through is OMR.
 * Safe to run again: the exam and one sheet per roll number are updated in place.
 *
 *   php artisan db:seed --class=CoeOmrDummySeeder
 */
class CoeOmrDummySeeder extends Seeder
{
    private const COMPONENT_MAP_ID = 159;

    private const EXAM_NAME = 'Climate - Written (dummy)';

    private const QUESTIONS = 50;

    /** roll number, OT code, name, correct, wrong, blank */
    private const SHEETS = [
        ['t2-001', 'K09', 'B SIVACHANDRAN',  42, 6, 2],
        ['t2-002', 'O13', 'PRANAY MITTAL',   38, 9, 3],
        ['t2-003', 'I03', 'RIA KAUR SETHI',  45, 4, 1],
        ['t2-004', 'K18', 'VIVEK SHINDE',    31, 15, 4],
        ['t2-005', 'B40', 'ADITYA ACHARYA',  36, 10, 4],
    ];

    public function run(): void
    {
        $now = now();

        DB::transaction(function () use ($now) {
            $exam = ['drive_component_map_id' => self::COMPONENT_MAP_ID, 'name' => self::EXAM_NAME];
            DB::table('exams')->updateOrInsert($exam, [
                'course'               => 'TEST-PHASE-III-MEMO/NOTICE/DISCIPLINE',
                'course_master_pk'     => 1996272425,
                'examination_drive_id' => 415,
                'subject_master_pk'    => 19,
                'component_master_pk'  => 28,
                'subject_name'         => 'Climate',
                'component_name'       => 'Written',
                'exam_mode'            => 'Online',
                'exam_type'            => 'Online Objective',
                'exam_date'            => '2026-07-07',
                'total_questions'      => self::QUESTIONS,
                'marks_correct'        => 1.00,
                'marks_wrong'          => 0.00,
                'max_marks'            => 100.00,
                'passing_marks'        => 40.00,
                'notes'                => 'Dummy data for Sargam dev (OMR fetch test)',
                'created_at'           => $now,
                'updated_at'           => $now,
            ]);
            $examId = (int) DB::table('exams')->where($exam)->value('id');

            foreach (self::SHEETS as [$roll, $ot, $name, $correct, $wrong, $blank]) {
                // 1 mark per correct answer, no negative marking.
                $score = (float) $correct;

                DB::table('sheets')->updateOrInsert(
                    ['exam_id' => $examId, 'roll_number' => $roll],
                    [
                        'upload_name'    => "omr_{$roll}.jpg",
                        'path'           => "omr-sheets/exam-{$examId}/omr_{$roll}.jpg",
                        'file_hash'      => sha1($examId . $roll),
                        'page'           => 1,
                        'candidate_name' => $name,
                        'name_source'    => 'ocr',
                        'ot_code'        => $ot,
                        'series'         => 'A',
                        'upload_series'  => 'A',
                        'review'         => json_encode([]),
                        'status'         => 'verified',
                        'error'          => null,
                        'correct'        => $correct,
                        'wrong'          => $wrong,
                        'multiple'       => 0,
                        'blank'          => $blank,
                        'max_questions'  => self::QUESTIONS,
                        'score'          => $score,
                        'percentage'     => round($score / self::QUESTIONS * 100, 2),
                        'reviewed_by'    => null,
                        'reviewed_at'    => $now,
                        'created_at'     => $now,
                        'updated_at'     => $now,
                    ]
                );
            }
        });
    }
}
