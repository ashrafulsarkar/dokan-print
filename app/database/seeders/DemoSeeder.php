<?php

namespace Database\Seeders;

use App\Actions\CreateOrder;
use App\Actions\Shops\CreateShop;
use App\Enums\UploadKind;
use App\Models\Shop;
use App\Models\Upload;
use App\Models\User;
use App\Services\Files\FileStore;
use FPDF;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

/** Demo shop, super admin and a few sample orders (§18-7). */
class DemoSeeder extends Seeder
{
    public function run(): void
    {
        User::query()->updateOrCreate(['email' => 'admin@dokanprint.test'], [
            'name' => 'Super Admin',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
            'is_super_admin' => true,
        ]);

        $owner = User::query()->updateOrCreate(['email' => 'owner@dokanprint.test'], [
            'name' => 'রহিম উদ্দিন',
            'phone' => '01700000000',
            'password' => Hash::make('password'),
            'email_verified_at' => now(),
        ]);

        if (Shop::query()->where('slug', 'demo')->exists()) {
            return;
        }

        $shop = app(CreateShop::class)->handle($owner, [
            'name' => 'রহিম কম্পিউটার ও প্রিন্ট',
            'slug' => 'demo',
            'phone' => '01700000000',
            'address' => 'কলেজ রোড, ব্রাহ্মণবাড়িয়া',
            'district' => 'brahmanbaria',
            'upazila' => 'sadar',
        ]);
        $shop->forceFill(['welcome_message' => 'স্বাগতম! ফাইল পাঠিয়ে কাউন্টারে টোকেন নম্বর বলুন।'])->save();

        $create = app(CreateOrder::class);

        $create->handle($shop, [
            'items' => [['upload_id' => $this->pdfUpload($shop, 'admission-form.pdf', 3)->id, 'copies' => 2]],
            'name' => 'করিম',
            'phone' => '01811111111',
            'note' => 'শুধু ২ নম্বর পাতা রঙিন',
        ]);

        $create->handle($shop, [
            'items' => [['upload_id' => $this->pdfUpload($shop, 'cv.pdf', 2)->id]],
        ]);

        $create->handle($shop, [
            'items' => [['upload_id' => $this->photoUpload($shop)->id]],
            'name' => 'সালমা',
            'note' => 'নীল ব্যাকগ্রাউন্ড দিবেন',
        ]);
    }

    private function pdfUpload(Shop $shop, string $name, int $pages): Upload
    {
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetFont('Helvetica', '', 28);
        for ($i = 1; $i <= $pages; $i++) {
            $pdf->AddPage();
            $pdf->Text(30, 40, "DokanPrint demo - {$name} - page {$i}");
        }

        return $this->upload($shop, UploadKind::Document, $name, $pdf->Output('S'), 'pdf', ['page_count' => $pages, 'page_count_verified' => true]);
    }

    private function photoUpload(Shop $shop): Upload
    {
        $img = imagecreatetruecolor(900, 1200);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 210, 225));
        imagefilledellipse($img, 450, 520, 360, 460, imagecolorallocate($img, 224, 172, 140));
        ob_start();
        imagejpeg($img, null, 90);
        $jpeg = ob_get_clean();

        return $this->upload($shop, UploadKind::Photo, 'IMG_2041.jpg', $jpeg, 'jpg', ['warnings' => [], 'processed' => false]);
    }

    private function upload(Shop $shop, UploadKind $kind, string $name, string $bytes, string $ext, array $meta): Upload
    {
        $files = app(FileStore::class);
        $upload = Upload::create([
            'shop_id' => $shop->id, 'kind' => $kind, 'original_name' => $name, 'size_bytes' => strlen($bytes),
            'total_chunks' => 1, 'received_chunks' => 1,
        ]);
        $path = $files->put($files->uploadDir($upload->id)."/source.{$ext}", $bytes);
        $upload->forceFill(['path' => $path, 'mime' => $files->mime($path), 'meta' => $meta, 'completed_at' => now()])->save();

        return $upload;
    }
}
