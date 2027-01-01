<?php

namespace Database\Seeders;

use App\Models\Holiday;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/**
 * LBSNAA holidays for 2027, from O.M. A-50/10/2011-ADM dated 18 December 2026.
 * Safe to re-run: only the 2027 rows are replaced.
 */
class Holiday2027Seeder extends Seeder
{
    public function run(): void
    {
        // Annexure-I
        $gazetted = [
            ['2027-01-26', 'Republic Day'],
            ['2027-03-10', "Idu'l Fitr"],
            ['2027-03-23', 'Holi'],
            ['2027-03-26', 'Good Friday'],
            ['2027-04-15', 'Ram Navami'],
            ['2027-04-19', 'Mahavir Jayanti'],
            ['2027-05-17', 'Id-ul-Zuha (Bakrid)'],
            ['2027-05-20', 'Buddha Purnima'],
            ['2027-06-16', 'Muharram'],
            ['2027-08-15', 'Independence Day'],
            ['2027-08-15', "Milad-un-Nabi or Id-e-Milad (Prophet Mohammad's Birthday)"],
            ['2027-08-25', 'Janmashtami (Vaishnav)'],
            ['2027-10-02', "Mahatma Gandhi's Birthday"],
            ['2027-10-09', 'Dussehra (Vijaya Dashmi)'],
            ['2027-10-29', 'Diwali (Deepavali)'],
            ['2027-11-14', "Guru Nanak's Birthday"],
            ['2027-12-25', 'Christmas Day'],
        ];

        // Annexure-II
        $restricted = [
            ['2027-01-01', "New Year's Day"],
            ['2027-01-14', 'Makar Sankranti / Magha Bihu'],
            ['2027-01-15', "Pongal, Guru Govind Singh's Birthday"],
            ['2027-02-11', 'Shri Panchami / Basant Panchami'],
            ['2027-02-19', 'Shivaji Jayanti'],
            ['2027-02-20', "Guru Ravi Das's Birthday"],
            ['2027-03-02', 'Swami Dayananda Saraswati Birthday'],
            ['2027-03-05', 'Jamat-Ul-Vida'],
            ['2027-03-06', 'Maha Shivratri'],
            ['2027-03-22', 'Holika Dahan, Dolyatra'],
            ['2027-03-27', 'Jhanda Aarohan'],
            ['2027-03-28', 'Easter Sunday'],
            ['2027-04-07', 'Chaitra Sukladi / Gudi Padava / Ugadi / Cheti Chand / 1st Navratra'],
            ['2027-04-14', "Vaisakhi / Vishu / Meshadi (Tamil New Year's Day)"],
            ['2027-04-15', 'Vaisakhadi (Bengal) / Bahag Bihu (Assam)'],
            ['2027-05-09', "Guru Rabindranath Tagore's Birthday"],
            ['2027-07-05', 'Rath Yatra'],
            ['2027-08-15', "Parsi New Year's Day / Navroj"],
            ['2027-08-17', 'Raksha Bandhan'],
            ['2027-09-04', 'Ganesh Chaturthi / Vinayaka Chaturthi'],
            ['2027-09-12', 'Onam or Thiru Onam Day'],
            ['2027-10-06', 'Dussehra (Saptami)'],
            ['2027-10-07', 'Dussehra (Mahashtami)'],
            ['2027-10-08', 'Dussehra (Mahanavami)'],
            ['2027-10-15', "Maharishi Valmiki's Birthday"],
            ['2027-10-18', 'Karaka Chaturthi (Karwa Chouth)'],
            ['2027-10-28', 'Naraka Chaturdasi'],
            ['2027-10-30', 'Govardhan Puja'],
            ['2027-10-31', 'Bhai Duj'],
            ['2027-11-04', 'Pratihar Shashthi or Surya Shashthi (Chhat Puja)'],
            ['2027-11-24', "Guru Teg Bahadur's Martyrdom Day"],
            ['2027-12-12', "Hazarat Ali's Birthday"],
            ['2027-12-24', 'Christmas Eve'],
        ];

        DB::transaction(function () use ($gazetted, $restricted) {
            Holiday::where('year', 2027)->delete();

            foreach (['gazetted' => $gazetted, 'restricted' => $restricted] as $type => $holidays) {
                foreach ($holidays as [$date, $name]) {
                    Holiday::create([
                        'holiday_name' => $name,
                        'holiday_date' => $date,
                        'holiday_type' => $type,
                        'description' => $name,
                        'year' => 2027,
                    ]);
                }
            }
        });

        $this->command->info('LBSNAA Holidays for 2027 seeded successfully!');
    }
}
