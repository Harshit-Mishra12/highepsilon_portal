<?php
/**
 * LOCAL DEVELOPMENT ONLY. Fills the dev database with realistic-looking sample records so the Admin pages (Lawyer queue, Profiles,
 * Accounts, Practices) show every state: submitted / more-information / rejected / approved applications with real PDF + PNG
 * credential files, profiles in all review states, suspended/reinstated accounts with the reason, the admin who acted and who raised
 * the request, and practices with plan terms.
 *
 * Usage (from portal/admin):  php ../../tools/seed-realistic-admin-data.php
 * Safe to run again: records are keyed by e-mail / reference and are updated, not duplicated. Existing logins and passwords are not
 * changed. Refuses to run outside APP_ENV=local.
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use HighEpsilon\Platform\Support\Scanner;

chdir(__DIR__.'/../portal/admin');
require getcwd().'/vendor/autoload.php';
$app = require getcwd().'/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
if (! app()->environment('local')) {
    fwrite(STDERR, "Refused: APP_ENV must be local.\n");
    exit(1);
}

// ---------------------------------------------------------------- document generators (real PDF and PNG bytes)
function pdfBytes(array $lines, string $heading): string
{
    $esc = fn ($s) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $s);
    $c = "0.45 0.35 0.2 RG 2 w 30 30 535 782 re S 0.7 w 38 38 519 766 re S\nBT /F2 20 Tf 60 760 Td (".$esc($heading).") Tj ET\n";
    $y = 710;
    foreach ($lines as $line) {
        if ($line === '') { $y -= 12; continue; }
        $bold = str_starts_with($line, '**');
        $c .= 'BT /'.($bold ? 'F2' : 'F1').' '.($bold ? 13 : 12).' Tf 60 '.$y.' Td ('.$esc(ltrim($line, '*')).") Tj ET\n";
        $y -= 22;
    }
    $c .= "BT /F1 8 Tf 60 52 Td (Specimen copy for development use - not an official document) Tj ET\n";
    $objs = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R /F2 5 0 R >> >> /Contents 6 0 R >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold >>',
        '<< /Length '.strlen($c)." >>\nstream\n".$c."endstream",
    ];
    $out = "%PDF-1.4\n";
    $offsets = [];
    foreach ($objs as $i => $o) {
        $offsets[] = strlen($out);
        $out .= ($i + 1)." 0 obj\n".$o."\nendobj\n";
    }
    $xref = strlen($out);
    $out .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
    foreach ($offsets as $o) {
        $out .= sprintf("%010d 00000 n \n", $o);
    }

    return $out."trailer\n<< /Size ".(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

function pngBytes(string $title, array $lines): string
{
    $img = imagecreatetruecolor(1000, 680);
    $paper = imagecolorallocate($img, 250, 246, 235);
    $ink = imagecolorallocate($img, 35, 40, 60);
    $gold = imagecolorallocate($img, 150, 115, 50);
    $grey = imagecolorallocate($img, 140, 140, 140);
    imagefill($img, 0, 0, $paper);
    imagerectangle($img, 18, 18, 981, 661, $gold);
    imagerectangle($img, 26, 26, 973, 653, $gold);
    $font = 'C:/Windows/Fonts/arial.ttf';
    $bold = 'C:/Windows/Fonts/arialbd.ttf';
    $ttf = function_exists('imagettftext') && is_file($font) && is_file($bold);
    $text = function (int $size, int $x, int $y, $color, string $s, bool $b = false) use ($img, $ttf, $font, $bold) {
        $ttf ? imagettftext($img, $size, 0, $x, $y, $color, $b ? $bold : $font, $s) : imagestring($img, 5, $x, $y - 14, $s, $color);
    };
    $text(26, 70, 100, $ink, $title, true);
    $y = 180;
    foreach ($lines as $l) {
        $text(18, 70, $y, $ink, $l);
        $y += 46;
    }
    $text(10, 70, 635, $grey, 'Specimen copy for development use - not an official document');
    ob_start();
    imagepng($img);

    return ob_get_clean();
}

function storeFile(string $bytes, string $ext): string
{
    $path = 'credentials/'.Str::random(40).'.'.$ext;
    Storage::disk('local')->put($path, $bytes);

    return $path;
}

// ---------------------------------------------------------------- people
$now = now();
$admin = DB::table('users')->where('account_type', 'admin')->orderBy('id')->first();
DB::table('users')->where('id', $admin->id)->update(['name' => 'Platform Administrator']);

/** key => [name, email, mobile, city, district, bar council, enrolment, years, areas, courts, languages, fee ₹, qualification, summary] */
$lawyers = [
    'mishra' => ['Adv. Kavita Mishra', 'kavita.mishra@advocates.example.test', '+91 98390 41127', 'Lucknow', 'Lucknow', 'Bar Council of Uttar Pradesh', 'UP/4127/2014', 11, ['Family', 'Civil'], ['District', 'High Court'], ['Hindi', 'English'], 900, 'LLB, University of Lucknow (2013)', 'Matrimonial disputes, maintenance and child custody matters before the Family Court and Lucknow Bench.'],
    'tripathi' => ['Adv. Deepak Tripathi', 'deepak.tripathi@advocates.example.test', '+91 94152 77306', 'Kanpur', 'Kanpur Nagar', 'Bar Council of Uttar Pradesh', 'UP/8815/2017', 8, ['Criminal'], ['District', 'Sessions'], ['Hindi'], 700, 'LLB, CSJM University Kanpur (2016)', 'Bail, quashing and trial work in Sessions Courts, with a focus on cheque dishonour and cyber offences.'],
    'rastogi' => ['Adv. Shalini Rastogi', 'shalini.rastogi@advocates.example.test', '+91 97586 22091', 'Bareilly', 'Bareilly', 'Bar Council of Uttar Pradesh', 'UP/2290/2019', 6, ['Property', 'Consumer'], ['District', 'Consumer Forum'], ['Hindi', 'English'], 600, 'LLB, MJP Rohilkhand University (2018)', 'Property title verification, partition suits and consumer complaints.'],
    'bhatnagar' => ['Adv. Arjun Bhatnagar', 'arjun.bhatnagar@advocates.example.test', '+91 99273 18450', 'Agra', 'Agra', 'Bar Council of Uttar Pradesh', 'UP/6034/2012', 13, ['Civil', 'Property'], ['District', 'High Court'], ['Hindi', 'English'], 1100, 'LLB, Dr. B. R. Ambedkar University Agra (2011)', 'Civil and property litigation including injunctions and recovery suits.'],
    'ansari' => ['Adv. Nasreen Ansari', 'nasreen.ansari@advocates.example.test', '+91 98370 55218', 'Aligarh', 'Aligarh', 'Bar Council of Uttar Pradesh', 'UP/1573/2020', 5, ['Family', 'Criminal'], ['District'], ['Hindi', 'Urdu'], 500, 'LLB, Aligarh Muslim University (2019)', 'Family and criminal matters in the Aligarh district courts.'],
    'rpsingh' => ['Adv. Ravi Pratap Singh', 'ravi.pratapsingh@advocates.example.test', '+91 93358 91072', 'Gorakhpur', 'Gorakhpur', 'Bar Council of Uttar Pradesh', 'UP/9920/2021', 4, ['Civil'], ['District'], ['Hindi'], 400, 'LLB, DDU Gorakhpur University (2020)', 'Civil suits and revenue court matters.'],
    'dwivedi' => ['Adv. Sunil Dwivedi', 'sunil.dwivedi@advocates.example.test', '+91 94505 33814', 'Jhansi', 'Jhansi', 'Bar Council of Uttar Pradesh', 'UP/3342/2016', 9, ['Labour', 'Civil'], ['District', 'Labour Court'], ['Hindi'], 500, 'LLB, Bundelkhand University (2015)', 'Service and labour disputes.'],
    'saxena' => ['Adv. Tanvi Saxena', 'tanvi.saxena@advocates.example.test', '+91 98100 64417', 'Lucknow', 'Lucknow', 'Bar Council of Uttar Pradesh', 'UP/5578/2015', 10, ['Corporate', 'Tax'], ['High Court', 'Tribunal'], ['English', 'Hindi'], 1800, 'LLB, Faculty of Law, Lucknow University (2014); LLM Corporate Law', 'GST and income-tax appeals, company law compliance and contract advisory for small businesses.'],
    'nigam' => ['Adv. Rekha Nigam', 'rekha.nigam@advocates.example.test', '+91 99359 20763', 'Lucknow', 'Lucknow', 'Bar Council of Uttar Pradesh', 'UP/7106/2013', 12, ['Property', 'Family'], ['District', 'High Court'], ['Hindi', 'English'], 1200, 'LLB, University of Lucknow (2012)', 'Registered sale deeds, wills, partition and succession matters.'],
    'qureshi' => ['Adv. Faisal Qureshi', 'faisal.qureshi@advocates.example.test', '+91 95570 48129', 'Meerut', 'Meerut', 'Bar Council of Uttar Pradesh', 'UP/4890/2018', 7, ['Criminal', 'Civil'], ['District', 'Sessions'], ['Hindi', 'Urdu', 'English'], 800, 'LLB, Chaudhary Charan Singh University (2017)', 'Criminal defence and civil recovery matters in Meerut.'],
    'dubey' => ['Adv. Lalita Dubey', 'lalita.dubey@advocates.example.test', '+91 94150 70936', 'Varanasi', 'Varanasi', 'Bar Council of Uttar Pradesh', 'UP/2815/2011', 14, ['Family', 'Property'], ['District', 'High Court'], ['Hindi', 'English'], 1000, 'LLB, Banaras Hindu University (2010)', 'Divorce, succession and property settlement matters.'],
    'srivastava' => ['Adv. Manoj Srivastava', 'manoj.srivastava@advocates.example.test', '+91 98390 66205', 'Prayagraj', 'Prayagraj', 'Bar Council of Uttar Pradesh', 'UP/1264/2009', 16, ['Service', 'Civil'], ['High Court'], ['Hindi', 'English'], 2200, 'LLB, University of Allahabad (2008)', 'Service matters and writ petitions before the Allahabad High Court.'],
    'rawat' => ['Adv. Geeta Rawat', 'geeta.rawat@advocates.example.test', '+91 97601 13478', 'Moradabad', 'Moradabad', 'Bar Council of Uttar Pradesh', 'UP/6671/2016', 9, ['Consumer', 'Civil'], ['District', 'Consumer Forum'], ['Hindi', 'English'], 650, 'LLB, MJP Rohilkhand University (2015)', 'Consumer complaints, insurance claims and civil recovery.'],
    'chauhan' => ['Adv. Abhishek Chauhan', 'abhishek.chauhan@advocates.example.test', '+91 96750 29984', 'Noida', 'Gautam Buddha Nagar', 'Bar Council of Uttar Pradesh', 'UP/7712/2018', 7, ['Property', 'Consumer'], ['District', 'Consumer Forum'], ['Hindi', 'English'], 750, 'LLB, Amity Law School (2017)', 'Builder-buyer disputes and RERA complaints.'],
    'joshi' => ['Adv. Pallavi Joshi', 'pallavi.joshi@advocates.example.test', '+91 98971 40026', 'Dehradun', 'Dehradun', 'Bar Council of Uttarakhand', 'UK/1189/2019', 6, ['Family', 'Labour'], ['District'], ['Hindi', 'English'], 700, 'LLB, Doon University (2018)', 'Family and employment matters.'],
];
// existing accounts re-labelled in place: key => [user id, new e-mail or null to keep]
$existingLawyers = ['mishra' => [3, 1], 'tripathi' => [4, 1], 'rastogi' => [5, 1], 'saxena' => [7, 1]];
$clientsNew = [
    2 => ['Priyanka Chaturvedi', 'priyanka.chaturvedi@mail.example.test'], 6 => ['Mohit Bansal', 'mohit.bansal@mail.example.test'],
    8 => ['Ankit Pathak', 'ankit.pathak@mail.example.test'], 9 => ['Seema Kulshreshtha', 'seema.kulshreshtha@mail.example.test'],
    10 => ['Gaurav Jaiswal', 'gaurav.jaiswal@mail.example.test'], 28 => ['Kiran Bajpai', 'kiran.bajpai@mail.example.test'],
];
foreach ($clientsNew as $id => [$name, $email]) {
    DB::table('users')->where('id', $id)->update(['name' => $name, 'email' => $email]);
}
DB::table('users')->where('id', 11)->update(['name' => 'Ritu Malhotra']);
DB::table('users')->where('id', 12)->update(['name' => 'Adv. Harish Chandra Pandey']);
DB::table('users')->where('id', 14)->update(['name' => 'Sandeep Awasthi']);

$userId = [];
foreach ($lawyers as $key => $l) {
    if (isset($existingLawyers[$key])) {
        $id = $existingLawyers[$key][0];
        DB::table('users')->where('id', $id)->update(['name' => $l[0], 'email' => $l[1], 'mobile' => $l[2]]);
    } else {
        $id = DB::table('users')->where('email', $l[1])->value('id') ?? DB::table('users')->insertGetId(['name' => $l[0], 'email' => $l[1], 'mobile' => $l[2], 'password' => Hash::make(Str::random(32)),
            'account_type' => 'lawyer', 'account_status' => 'active', 'email_verified_at' => $now->copy()->subDays(rand(20, 40)), 'public_id' => 'LAW-'.Str::ulid(), 'created_at' => $now->copy()->subDays(rand(20, 40)), 'updated_at' => $now]);
    }
    $userId[$key] = $id;
}
$newClients = [
    'nayak' => ['Suresh Nayak', 'suresh.nayak@mail.example.test', '+91 98390 11872'], 'rathore' => ['Meenakshi Rathore', 'meenakshi.rathore@mail.example.test', '+91 99190 40235'],
    'khurana' => ['Aditya Khurana', 'aditya.khurana@mail.example.test', '+91 98730 66418'], 'hasan' => ['Zoya Hasan', 'zoya.hasan@mail.example.test', '+91 96340 22759'],
    'chaudhary' => ['Dinesh Chaudhary', 'dinesh.chaudhary@mail.example.test', '+91 94120 83561'], 'goyal' => ['Bhavna Goyal', 'bhavna.goyal@mail.example.test', '+91 98970 31644'],
];
foreach ($newClients as $key => [$name, $email, $mobile]) {
    $userId[$key] = DB::table('users')->where('email', $email)->value('id') ?? DB::table('users')->insertGetId(['name' => $name, 'email' => $email, 'mobile' => $mobile, 'password' => Hash::make(Str::random(32)),
        'account_type' => 'client', 'account_status' => 'active', 'email_verified_at' => $now->copy()->subDays(rand(10, 60)), 'public_id' => 'CLI-'.Str::ulid(), 'created_at' => $now->copy()->subDays(rand(10, 60)), 'updated_at' => $now]);
}
// the six earlier directory lawyers keep their accounts; only the text around them changes
$older = [15 => ['Adv. Anita Verma', 'Verma Law Chambers'], 16 => ['Adv. Rohit Sharma', 'Sharma Criminal Law Associates'], 17 => ['Adv. Meera Iyer', 'Iyer & Iyer Advocates'],
    18 => ['Adv. Imran Khan', 'Khan Legal Services'], 19 => ['Adv. Pooja Singh', 'Singh Labour & Civil Chambers'], 20 => ['Adv. Sanjay Gupta', 'Gupta Tax & Corporate Counsel']];

// ---------------------------------------------------------------- applications + credential files
DB::table('credential_files')->get()->each(function ($f) {
    Storage::disk('local')->delete($f->path);
});
DB::table('credential_files')->delete();

/** status per new/relabelled lawyer: [application status, revision, reviews[], profile status] */
$plan = [
    'mishra' => ['submitted', 1, [], null], 'tripathi' => ['submitted', 1, [], null],
    'rastogi' => ['submitted', 2, [['more_information', 1, 'The enrolment number on the form (UP/2290/2019) does not match the certificate. Please upload a clearer copy of the full enrolment certificate.', 9]], null],
    'bhatnagar' => ['more_information', 1, [['more_information', 1, 'The scanned ID card is cut off at the right edge and the enrolment date is unreadable. Please re-upload the complete card.', 4]], null],
    'ansari' => ['more_information', 1, [['more_information', 1, 'Please add your law degree certificate; only the enrolment certificate was attached.', 2]], null],
    'rpsingh' => ['rejected', 1, [['rejected', 1, 'The enrolment number could not be verified with the State Bar Council register and the certificate shows signs of alteration.', 12]], null],
    'dwivedi' => ['rejected', 1, [['rejected', 1, 'The uploaded certificate belongs to a different person (name does not match the account holder).', 6]], null],
    'saxena' => ['approved', 1, [['approved', 1, 'Enrolment certificate and ID card checked against the Bar Council record. Details match.', 20]], 'published'],
    'nigam' => ['approved', 1, [['approved', 1, 'Enrolment certificate and ID card checked. Details match the register.', 15]], 'pending_review'],
    'qureshi' => ['approved', 1, [['approved', 1, 'Credentials verified against the Bar Council record.', 14]], 'pending_review'],
    'dubey' => ['approved', 1, [['approved', 1, 'Credentials verified against the Bar Council record.', 25]], 'changes_requested'],
    'srivastava' => ['approved', 1, [['approved', 1, 'Credentials verified; Allahabad High Court enrolment confirmed.', 30]], 'changes_requested'],
    'rawat' => ['approved', 1, [['approved', 1, 'Credentials verified against the Bar Council record.', 22]], 'published'],
    'chauhan' => ['approved', 1, [['approved', 1, 'Credentials verified against the Bar Council record.', 28]], 'published'],
    'joshi' => ['approved', 1, [['approved', 1, 'Credentials verified against the Uttarakhand Bar Council record.', 8]], 'draft'],
];

// ClamAV needs ~30 s to load its signatures per call, so every new file is stored as pending_scan and ONE scan pass over all of
// them runs at the end (same scanner and fail-closed rule as the upload path: only an exit code of 0 marks files clean).
$scan = fn (string $path): string => 'pending_scan';
$addFiles = function (int $appId, int $revision, array $l, bool $withDegree, int $daysAgo) use ($scan, $now) {
    $docs = [];
    $docs[] = ['Enrolment-Certificate-'.str_replace('/', '-', $l[6]).'.pdf', 'pdf', pdfBytes(['**'.$l[5], '', 'This is to certify that', '**'.strtoupper(str_replace('Adv. ', '', $l[0])), 'is enrolled as an Advocate on the roll of the State Bar Council.', '', 'Enrolment No.      : '.$l[6], 'Date of enrolment : '.explode('/', $l[6])[2].'-07-15', 'Place              : '.$l[3], '', '', 'Secretary, State Bar Council'], 'CERTIFICATE OF ENROLMENT')];
    $docs[] = ['Bar-ID-Card-'.Str::slug($l[3]).'.png', 'png', pngBytes('ADVOCATE IDENTITY CARD', ['Name        : '.str_replace('Adv. ', '', $l[0]), 'Enrolment : '.$l[6], 'Council    : '.$l[5], 'City         : '.$l[3]])];
    if ($withDegree) {
        $docs[] = ['LLB-Degree-Certificate.pdf', 'pdf', pdfBytes(['**'.$l[12], '', 'The degree of Bachelor of Laws (LL.B.) has been conferred upon', '**'.strtoupper(str_replace('Adv. ', '', $l[0])), 'having passed the prescribed examination in the First Division.'], 'DEGREE CERTIFICATE')];
    }
    foreach ($docs as [$name, $ext, $bytes]) {
        $path = storeFile($bytes, $ext);
        DB::table('credential_files')->insert(['lawyer_application_id' => $appId, 'revision' => $revision, 'path' => $path, 'original_name' => $name, 'scan_status' => $scan($path),
            'created_at' => $now->copy()->subDays($daysAgo), 'updated_at' => $now->copy()->subDays($daysAgo)]);
    }
};

foreach ($plan as $key => [$status, $revision, $reviews, $profileStatus]) {
    $l = $lawyers[$key];
    $uid = $userId[$key];
    $first = $reviews[0][3] ?? 3;
    $reason = $reviews ? end($reviews)[2] : null;
    $app = DB::table('lawyer_applications')->where('user_id', $uid)->first();
    $values = ['status' => $status, 'revision' => $revision, 'bar_council' => $l[5], 'enrolment_number' => $l[6], 'practice_name' => $l[0] === 'Adv. Harish' ? '' : str_replace('Adv. ', '', $l[0]).' Chambers',
        'city' => $l[3], 'review_reason' => $status === 'submitted' ? null : $reason, 'updated_at' => $now->copy()->subDays(max(0, $first - 1))];
    if ($key === 'rastogi') {
        $values['review_reason'] = null;
    }
    if ($app) {
        DB::table('lawyer_applications')->where('id', $app->id)->update($values);
        $appId = $app->id;
    } else {
        $appId = DB::table('lawyer_applications')->insertGetId($values + ['user_id' => $uid, 'reference' => (string) Str::uuid(), 'created_at' => $now->copy()->subDays($first + 3)]);
    }
    DB::table('application_reviews')->where('lawyer_application_id', $appId)->delete();
    DB::table('application_versions')->where('lawyer_application_id', $appId)->delete();
    for ($r = 1; $r <= $revision; $r++) {
        DB::table('application_versions')->insert(['lawyer_application_id' => $appId, 'revision' => $r, 'details' => json_encode(['city' => $l[3], 'bar_council' => $l[5], 'practice_name' => $values['practice_name'], 'enrolment_number' => $l[6]]), 'created_at' => $now->copy()->subDays($first + 4 - $r)]);
    }
    foreach ($reviews as [$decision, $rev, $why, $ago]) {
        DB::table('application_reviews')->insert(['lawyer_application_id' => $appId, 'reviewer_id' => $admin->id, 'revision' => $rev, 'decision' => $decision, 'reason' => $why, 'created_at' => $now->copy()->subDays($ago)]);
    }
    echo "application $key ($status r$revision)\n";
    if ($revision === 2) { // earlier upload that was asked to be replaced, plus the new one
        $addFiles($appId, 1, [$l[0], $l[1], $l[2], $l[3], $l[4], $l[5], $l[6], 0, 0, 0, 0, 0, $l[12]], false, 10);
    }
    $addFiles($appId, $revision, $l, in_array($status, ['approved', 'rejected'], true) || $key === 'tripathi', $revision === 2 ? 3 : max(1, $first));
}

// the older approved lawyers: realistic enrolment details, certificates for each
$olderLaw = [15 => ['Lucknow', 'UP/3319/2014', 12], 16 => ['Kanpur', 'UP/5521/2018', 8], 17 => ['Lucknow', 'UP/1108/2008', 18], 18 => ['Varanasi', 'UP/7745/2020', 6], 19 => ['Agra', 'UP/2634/2016', 10], 20 => ['Prayagraj', 'UP/0912/2004', 22]];
foreach ($older as $uid => [$name, $firm]) {
    [$city, $enrol, $years] = $olderLaw[$uid];
    DB::table('users')->where('id', $uid)->update(['mobile' => '+91 9'.rand(1000, 9999).rand(10000, 99999)]);
    $app = DB::table('lawyer_applications')->where('user_id', $uid)->first();
    DB::table('lawyer_applications')->where('id', $app->id)->update(['bar_council' => 'Bar Council of Uttar Pradesh', 'enrolment_number' => $enrol, 'practice_name' => $firm, 'city' => $city,
        'review_reason' => 'Enrolment certificate and ID card checked against the Bar Council record. Details match.']);
    DB::table('application_reviews')->where('lawyer_application_id', $app->id)->delete();
    DB::table('application_reviews')->insert(['lawyer_application_id' => $app->id, 'reviewer_id' => $admin->id, 'revision' => 1, 'decision' => 'approved',
        'reason' => 'Enrolment certificate and ID card checked against the Bar Council record. Details match.', 'created_at' => $now->copy()->subDays(rand(25, 33))]);
    DB::table('application_versions')->where('lawyer_application_id', $app->id)->delete();
    DB::table('application_versions')->insert(['lawyer_application_id' => $app->id, 'revision' => 1, 'details' => json_encode(['city' => $city, 'bar_council' => 'Bar Council of Uttar Pradesh', 'practice_name' => $firm, 'enrolment_number' => $enrol]), 'created_at' => $now->copy()->subDays(35)]);
    $addFiles($app->id, 1, [$name, '', '', $city, '', 'Bar Council of Uttar Pradesh', $enrol, 0, 0, 0, 0, 0, 'LL.B., University of Lucknow'], true, 34);
}
// Harish Chandra Pandey (existing approved account 12)
$app = DB::table('lawyer_applications')->where('user_id', 12)->first();
DB::table('lawyer_applications')->where('id', $app->id)->update(['bar_council' => 'Bar Council of Uttar Pradesh', 'enrolment_number' => 'UP/6402/2010', 'practice_name' => 'Pandey & Associates', 'city' => 'Lucknow',
    'review_reason' => 'Enrolment certificate checked against the Bar Council record. Details match.']);
DB::table('application_reviews')->where('lawyer_application_id', $app->id)->delete();
DB::table('application_reviews')->insert(['lawyer_application_id' => $app->id, 'reviewer_id' => $admin->id, 'revision' => 1, 'decision' => 'approved', 'reason' => 'Enrolment certificate checked against the Bar Council record. Details match.', 'created_at' => $now->copy()->subDays(40)]);
$addFiles($app->id, 1, ['Adv. Harish Chandra Pandey', '', '', 'Lucknow', '', 'Bar Council of Uttar Pradesh', 'UP/6402/2010', 0, 0, 0, 0, 0, 'LL.B., University of Lucknow'], false, 40);

// ---------------------------------------------------------------- profiles
$draftOf = fn (array $l, string $display) => ['display_name' => $display, 'city' => $l[3], 'district' => $l[4], 'languages' => $l[10], 'legal_areas' => $l[8], 'courts' => $l[9], 'qualifications' => $l[12],
    'experience_years' => $l[7], 'consultation_modes' => ['online', 'phone'], 'consultation_fee_minor' => $l[11] * 100, 'practice_summary' => $l[13], 'public_phone' => null, 'office_address' => null];
$profileReasons = [
    'changes_requested' => ['dubey' => 'Please remove the guarantee of outcomes from the practice summary and state the consultation fee for in-person meetings separately.',
        'srivastava' => 'The summary lists a court you are not enrolled to appear in. Please correct the courts list and resubmit.'],
];
$profiles = [];
foreach ($plan as $key => [$st, $rev, $rv, $ps]) {
    if ($ps) {
        $profiles[$userId[$key]] = [$lawyers[$key], $ps, $key];
    }
}
$olderProfileData = [15 => ['Lucknow', 'Lucknow', ['Hindi', 'English'], ['Family', 'Civil'], ['District', 'High Court'], 12, 800, 'LLB, University of Lucknow (2011)', 'Matrimonial, maintenance and civil suit matters in Lucknow courts.', 'draft'],
    16 => ['Kanpur', 'Kanpur Nagar', ['Hindi'], ['Criminal'], ['District', 'Sessions'], 8, 600, 'LLB, CSJM University Kanpur (2015)', 'Bail and trial work in criminal courts.', 'published'],
    17 => ['Lucknow', 'Lucknow', ['English', 'Hindi'], ['Property', 'Civil'], ['High Court'], 18, 1500, 'LLB, Delhi University (2005); LLM Property Law', 'Title disputes, partition and land acquisition before the High Court.', 'published'],
    18 => ['Varanasi', 'Varanasi', ['Hindi', 'Urdu'], ['Property', 'Consumer'], ['District', 'Consumer Forum'], 6, 500, 'LLB, Banaras Hindu University (2019)', 'Consumer complaints and property documentation.', 'published'],
    19 => ['Agra', 'Agra', ['Hindi', 'English'], ['Labour', 'Civil'], ['District', 'Labour Court'], 10, 700, 'LLB, Dr. B. R. Ambedkar University Agra (2013)', 'Industrial disputes and civil recovery suits.', 'published'],
    20 => ['Prayagraj', 'Prayagraj', ['Hindi', 'English'], ['Tax', 'Corporate'], ['High Court', 'Tribunal'], 22, 2000, 'LLB, University of Allahabad (2001); CA Inter', 'Direct and indirect tax litigation, ITAT and High Court appeals.', 'published'],
    12 => ['Lucknow', 'Lucknow', ['Hindi', 'English'], ['Civil', 'Criminal'], ['District', 'High Court'], 15, 1000, 'LLB, University of Lucknow (2009)', 'General civil and criminal practice at the Lucknow Bench.', 'published']];
foreach ($olderProfileData as $uid => [$city, $district, $langs, $areas, $courts, $years, $fee, $qual, $summary, $ps]) {
    $name = $older[$uid][0] ?? 'Adv. Harish Chandra Pandey';
    $l = [$name, '', '', $city, $district, '', '', $years, $areas, $courts, $langs, $fee, $qual, $summary];
    $profiles[$uid] = [$l, $ps, null];
}
foreach ($profiles as $uid => [$l, $ps, $key]) {
    $draft = $draftOf($l, $l[0]);
    $row = DB::table('lawyer_profiles')->where('user_id', $uid)->first();
    $values = ['draft' => json_encode($draft), 'status' => $ps, 'city' => $l[3], 'district' => $l[4], 'visible' => $key === 'chauhan' ? 0 : 1, 'consented_at' => $ps === 'draft' ? null : $now->copy()->subDays(5),
        'published' => $ps === 'published' ? json_encode($draft) : null, 'published_revision' => $ps === 'published' ? 1 : null, 'review_reason' => $ps === 'changes_requested' ? $profileReasons['changes_requested'][$key] : ($ps === 'published' ? 'Profile reviewed and published.' : null),
        'updated_at' => $now->copy()->subDays($ps === 'pending_review' ? rand(1, 3) : rand(4, 20))];
    if ($ps === 'changes_requested') {
        $values['published'] = null;
        $values['published_revision'] = null;
    }
    if ($row) {
        DB::table('lawyer_profiles')->where('id', $row->id)->update($values);
        $pid = $row->id;
    } else {
        $pid = DB::table('lawyer_profiles')->insertGetId($values + ['user_id' => $uid, 'revision' => 1, 'created_at' => $now->copy()->subDays(30)]);
    }
    DB::table('profile_reviews')->where('lawyer_profile_id', $pid)->delete();
    if ($ps === 'published') {
        DB::table('profile_reviews')->insert(['lawyer_profile_id' => $pid, 'reviewer_id' => $admin->id, 'revision' => 1, 'decision' => 'published', 'reason' => 'Profile reviewed and published.', 'snapshot' => json_encode($draft), 'created_at' => $now->copy()->subDays(rand(8, 25))]);
    }
    if ($ps === 'changes_requested') {
        DB::table('profile_reviews')->insert(['lawyer_profile_id' => $pid, 'reviewer_id' => $admin->id, 'revision' => 1, 'decision' => 'changes_requested', 'reason' => $profileReasons['changes_requested'][$key], 'snapshot' => json_encode($draft), 'created_at' => $now->copy()->subDays(4)]);
    }
}
// a published profile that was later amended and resubmitted: shows both the live and the pending text
$amend = DB::table('lawyer_profiles')->where('user_id', 17)->first();
$d = json_decode($amend->draft, true);
$d['practice_summary'] .= ' Now also accepting consultations on lease and tenancy agreements.';
DB::table('lawyer_profiles')->where('id', $amend->id)->update(['draft' => json_encode($d), 'status' => 'pending_review', 'revision' => 2, 'updated_at' => $now->copy()->subHours(5), 'consented_at' => $now->copy()->subHours(5)]);

// ---------------------------------------------------------------- practices and plan terms
$practiceIds = ['pandey' => 1, 'verma' => 2, 'sharma' => 3, 'iyer' => 4, 'khan' => 5, 'singh' => 6, 'gupta' => 7];
$names = ['pandey' => 'Pandey & Associates', 'verma' => 'Verma Law Chambers', 'sharma' => 'Sharma Criminal Law Associates', 'iyer' => 'Iyer & Iyer Advocates', 'khan' => 'Khan Legal Services', 'singh' => 'Singh Labour & Civil Chambers', 'gupta' => 'Gupta Tax & Corporate Counsel'];
foreach ($practiceIds as $k => $id) {
    DB::table('practices')->where('id', $id)->update(['name' => $names[$k], 'is_demo' => false]);
}
$newPractices = ['saxena' => ['Saxena Tax & Corporate Law Office', 'saxena'], 'rawat' => ['Rawat Consumer Law Associates', 'rawat'], 'chauhan' => ['Chauhan Property Law Chambers', 'chauhan']];
foreach ($newPractices as $k => [$name]) {
    $id = DB::table('practices')->where('owner_id', $userId[$k])->value('id') ?? DB::table('practices')->insertGetId(['name' => $name, 'owner_id' => $userId[$k], 'is_demo' => false, 'created_at' => $now->copy()->subDays(rand(15, 30)), 'updated_at' => $now]);
    DB::table('practices')->where('id', $id)->update(['name' => $name]);
    $practiceIds[$k] = $id;
    DB::table('memberships')->updateOrInsert(['practice_id' => $id, 'user_id' => $userId[$k]], ['role' => 'firm_administrator', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
}
// members beyond the owner
foreach ([['iyer', 'nigam', 'junior_lawyer'], ['pandey', null, 'clerk']] as [$p, $who, $role]) {
    $uid = $who ? $userId[$who] : 14;
    DB::table('memberships')->updateOrInsert(['practice_id' => $practiceIds[$p], 'user_id' => $uid], ['role' => $role, 'status' => 'active', 'created_at' => $now, 'updated_at' => $now]);
}
/** practice key => [seats, source, reference, starts (days from now), ends (days from now), history[[action, seats, daysAgo, note]]] */
$terms = [
    'pandey' => [2, 'admin_recorded', 'NEFT 410233918726', -80, 285, [['assigned', 2, 80, 'Annual plan for two lawyer seats. Payment confirmed in the firm\'s bank statement.']]],
    'verma' => [3, 'admin_recorded', 'NEFT 410399021184', -120, 245, [['assigned', 2, 120, 'Annual plan, two seats. Transfer confirmed on the bank statement.'], ['upgraded', 3, 45, 'Third seat added when a junior lawyer joined the practice.']]],
    'sharma' => [1, 'admin_recorded', 'UPI 7731 0045 2918', -356, 9, [['assigned', 1, 356, 'Annual single-seat plan paid by UPI.']]],
    'iyer' => [5, 'admin_recorded', 'RTGS HDFCR52026110200431', -190, 175, [['assigned', 3, 190, 'Annual plan for three seats. RTGS received.'], ['upgraded', 5, 60, 'Two more seats for a new junior lawyer and an associate.']]],
    'khan' => [1, 'admin_recorded', 'UPI 8820 1190 6372', -385, -20, [['assigned', 1, 385, 'Annual single-seat plan paid by UPI.']]],
    'gupta' => [4, 'admin_recorded', 'NEFT 410655027741', 5, 370, [['assigned', 4, 12, 'Renewal paid in advance; the new term starts when the current one ends.']]],
    'saxena' => [1, 'admin_recorded', 'UPI 9014 3358 7720', -32, 333, [['assigned', 1, 32, 'Annual single-seat plan paid by UPI.']]],
    'rawat' => [2, 'admin_recorded', 'NEFT 410701225560', -64, 301, [['assigned', 1, 64, 'Annual single-seat plan.'], ['upgraded', 2, 20, 'Second seat for an associate advocate.']]],
];
foreach ($terms as $k => [$seats, $source, $ref, $startDay, $endDay, $history]) {
    $pid = $practiceIds[$k];
    DB::table('practice_entitlements')->where('practice_id', $pid)->delete();
    DB::table('practice_entitlements')->insert(['practice_id' => $pid, 'lawyer_seats' => $seats, 'verified_payment_reference' => $ref, 'source' => $source, 'starts_at' => $now->copy()->addDays($startDay),
        'expires_at' => $now->copy()->addDays($endDay), 'created_at' => $now->copy()->addDays($startDay), 'updated_at' => $now]);
    DB::table('practice_entitlement_history')->where('practice_id', $pid)->delete();
    foreach ($history as [$action, $hs, $ago, $note]) {
        DB::table('practice_entitlement_history')->insert(['practice_id' => $pid, 'action' => $action, 'lawyer_seats' => $hs, 'starts_at' => $now->copy()->addDays($startDay), 'expires_at' => $now->copy()->addDays($endDay),
            'source' => $source, 'payment_reference' => $ref, 'actor_id' => $admin->id, 'reason' => $note, 'created_at' => $now->copy()->subDays($ago)]);
    }
}
DB::table('practice_entitlements')->where('practice_id', $practiceIds['singh'])->delete(); // Singh Chambers has no plan yet
DB::table('practice_entitlement_history')->where('practice_id', $practiceIds['singh'])->delete();
DB::table('practice_entitlements')->where('practice_id', $practiceIds['chauhan'])->delete();

// ---------------------------------------------------------------- support requests + suspensions
$ticket = function (int $requester, string $cat, string $subject, string $status, int $daysAgo, array $thread) use ($now, $admin): int {
    $existing = DB::table('support_tickets')->where(['requester_id' => $requester, 'subject' => $subject])->value('id');
    if ($existing) {
        return $existing;
    }
    $id = DB::table('support_tickets')->insertGetId(['requester_id' => $requester, 'category' => $cat, 'subject' => $subject, 'status' => $status, 'assigned_to' => $status === 'open' ? null : $admin->id,
        'created_at' => $now->copy()->subDays($daysAgo), 'updated_at' => $now->copy()->subDays(max(0, $daysAgo - 1))]);
    foreach ($thread as $i => [$author, $body]) {
        DB::table('support_replies')->insert(['support_ticket_id' => $id, 'author_id' => $author, 'body' => $body, 'created_at' => $now->copy()->subDays($daysAgo)->addHours($i * 5)]);
    }

    return $id;
};
DB::table('support_tickets')->where('id', 1)->update(['subject' => 'Question about my sale deed registration']);
DB::table('support_replies')->where('support_ticket_id', 1)->orderBy('id')->limit(1)->update(['body' => 'I uploaded my sale deed but I cannot see which pages my lawyer has access to. Can you explain how sharing works?']);
$act = function (int $user, string $from, string $to, string $reason, int $daysAgo) use ($now, $admin) {
    DB::table('account_actions')->insert(['user_id' => $user, 'actor_id' => $admin->id, 'previous_status' => $from, 'status' => $to, 'reason' => $reason, 'created_at' => $now->copy()->subDays($daysAgo)]);
    DB::table('users')->where('id', $user)->update(['account_status' => $to, 'updated_at' => $now]);
};
DB::table('account_actions')->delete();

// 1. Lawyer (Adv. Meera Iyer, 17) reports a client for abusive messages -> client Farah Siddiqui (26) suspended
$t = $ticket(17, 'account', 'Abusive messages from a client in case chat', 'resolved', 12, [
    [17, 'A client, Farah Siddiqui, has sent repeated abusive and threatening messages in the case chat after I advised against filing a second petition. I have saved screenshots. Please review the conversation and take action.'],
    [$admin->id, 'Thank you. We reviewed the conversation and the messages on 2, 5 and 7 December. The account has been suspended while we contact the client. You can keep working on the case from your side.']]);
$act(26, 'active', 'suspended', "Raised by lawyer Adv. Meera Iyer (support ticket #$t). Repeated abusive and threatening messages in the case chat on 2, 5 and 7 Dec after two written warnings. Suspended pending the client's response; chat history preserved.", 11);
// 2. Client asks to freeze own account after a lost phone -> client Dinesh Chaudhary suspended
$t = $ticket($userId['chaudhary'], 'account', 'Lost phone: please freeze my account', 'resolved', 9, [
    [$userId['chaudhary'], 'My phone was stolen yesterday and I was signed in to the app. Please block my account until I can change my password and sign in from a new device.'],
    [$admin->id, 'Done. Your account is suspended and all signed-in devices have been logged out. Write to us on this ticket when you are ready and we will reactivate it after confirming your details.']]);
$act($userId['chaudhary'], 'active', 'suspended', "Raised by the account holder, client Dinesh Chaudhary (support ticket #$t). Phone reported stolen while signed in; account frozen at the client's request and all sessions revoked. Reactivate only after identity is confirmed on the ticket.", 8);
// 3. Client complains about a lawyer -> lawyer Abhishek Chauhan suspended
$t = $ticket($userId['nayak'], 'other', 'Lawyer took the consultation fee but did not attend', 'in_progress', 6, [
    [$userId['nayak'], 'I paid for two online consultations with Adv. Abhishek Chauhan (6 Dec and 9 Dec). He did not join either time and has not replied to my messages. I would like a refund and want to report this.'],
    [$admin->id, 'We are sorry about this. Both bookings are being checked and the refund will be handled with the booking records. The lawyer\'s account has been suspended while we obtain his explanation.']]);
$act($userId['chauhan'], 'active', 'suspended', "Raised by client Suresh Nayak (support ticket #$t). Two paid consultations (6 and 9 Dec) were missed without notice and messages were unanswered. Suspended pending the lawyer's written explanation; the profile is hidden from the directory meanwhile.", 5);
// 4. Client with suspicious sign-ins: suspended, then reactivated after verification
$t = $ticket($userId['goyal'], 'account', 'Sign-in alerts from a city I have never visited', 'resolved', 20, [
    [$userId['goyal'], 'I received two sign-in alerts from a device I do not recognise. Please lock my account until I confirm it is safe.'],
    [$admin->id, 'We have suspended the account as a precaution. We will call you on your registered mobile number to confirm.'],
    [$admin->id, 'Identity confirmed by phone and the unknown sign-ins came from an old browser session. Your account is active again; please set a new password.']]);
$act($userId['goyal'], 'active', 'suspended', "Raised by the account holder, client Bhavna Goyal (support ticket #$t). Unrecognised sign-in alerts; precautionary suspension.", 19);
$act($userId['goyal'], 'suspended', 'active', "Requested on the same ticket (#$t). Identity confirmed by call to the registered mobile number; the unknown sessions were revoked. Account reactivated.", 17);
// Other open requests from both sides, no account action yet
$ticket($userId['rathore'], 'verification', 'Does the blue tick mean the lawyer is verified?', 'open', 2, [[$userId['rathore'], 'I am choosing between two lawyers. What does the verified mark next to a lawyer\'s name mean?']]);
$ticket($userId['mishra'], 'verification', 'Application submitted, how long does review take?', 'open', 1, [[$userId['mishra'], 'I submitted my enrolment certificate and ID card four days ago. Could you tell me the usual time for review?']]);
$ticket($userId['saxena'], 'practice', 'Add a clerk to our practice', 'in_progress', 3, [[$userId['saxena'], 'I want to add a clerk to my practice workspace but the invitation is not going through.'], [$admin->id, 'We are checking the invitation settings and will reply here shortly.']]);
$ticket($userId['khurana'], 'documents', 'Cannot download my signed agreement', 'open', 1, [[$userId['khurana'], 'The download button for my signed agreement shows an error. Please help.']]);
DB::table('users')->where('id', $userId['hasan'])->update(['account_status' => 'active']);

$pending = DB::table('credential_files')->where('scan_status', 'pending_scan')->pluck('path', 'id');
$binary = config('credentials.scanner_binary');
if ($binary && $pending->isNotEmpty()) {
    $args = [$binary, '--no-summary'];
    if (config('credentials.scanner_database')) {
        $args[] = '--database='.config('credentials.scanner_database');
    }
    $process = new Symfony\Component\Process\Process([...$args, '--', ...$pending->map(fn ($p) => Storage::disk('local')->path($p))->values()->all()]);
    $process->setTimeout(280);
    $process->run();
    $status = match ($process->getExitCode()) { 0 => 'clean', 1 => 'rejected', default => 'scanner_unavailable' };
    // exit 1 means at least one file was flagged: fall back to per-file scanning so only the flagged one is rejected
    if ($status === 'rejected') {
        foreach ($pending as $id => $p) {
            DB::table('credential_files')->where('id', $id)->update(['scan_status' => Scanner::scan(Storage::disk('local')->path($p)), 'updated_at' => now()]);
        }
    } else {
        DB::table('credential_files')->whereIn('id', $pending->keys())->update(['scan_status' => $status, 'updated_at' => now()]);
    }
    echo "scan pass: $status (".$pending->count()." files)\n";
} else {
    echo "No scanner configured: files remain pending_scan.\n";
}

echo "\nDone. Lawyer queue: ".DB::table('lawyer_applications')->count().' applications, '.DB::table('credential_files')->count()." files.\n";
