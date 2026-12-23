<?php

namespace App\Http\Controllers\Admin\COE;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;

/**
 * COE → Medal & Prize Management (Figma "Award Drives, Review & Prize Winners List (COE)" and
 * "Section Nominations – Training Induction & CRS", 2026-12-23).
 *
 * Design only for now, as COE Reports: every page shows the Figma sample data (101st FC, IAS
 * Phase-II), written in its view; nothing is read or saved. Buttons that would save, send or
 * download say so; buttons that open another designed screen open it.
 * shortcut: sample data in the views, replace with award / nomination tables when the flow is wired.
 */
class MedalPrizeController extends Controller
{
    /** Section => [name, sample award drive]. Figma's "Switch profile" is prototype only: a live user gets their own section. */
    public const SECTIONS = [
        'ti' => ['Training Induction', 'Prize Distribution – 101st FC'],
        'crs' => ['CRS', 'Prize Distribution – IAS Phase-II'],
    ];

    public function drives()
    {
        return view('admin.coe.medal_prize.drives');
    }

    public function review()
    {
        return view('admin.coe.medal_prize.review');
    }

    public function winners()
    {
        return view('admin.coe.medal_prize.winners');
    }

    /** Award Master (Settings): no Figma frame; built from what the other screens say about it. */
    public function awardMaster()
    {
        return view('admin.coe.medal_prize.award_master');
    }

    public function nominations(Request $request)
    {
        $section = $this->section($request);

        return view('admin.coe.medal_prize.nominations_'.$section, ['section' => $section]);
    }

    public function published(Request $request)
    {
        return view('admin.coe.medal_prize.published', ['section' => $this->section($request)]);
    }

    private function section(Request $request): string
    {
        return $request->query('section') === 'crs' ? 'crs' : 'ti';
    }
}
