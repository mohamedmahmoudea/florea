<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Product;
use App\Models\ProductSize;
use App\Services\StorePages;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ProductImageController extends Controller
{
    private const MAX_IMAGES = 10;

    private const SIZES = [1200, 800, 400];

    public function store(Request $request, Product $product)
    {
        $this->validateSizes($request);
        if (count($product->images ?? []) >= self::MAX_IMAGES) {
            return response()->json(['message' => 'وصلت لأقصى عدد صور (10).', 'errors' => ['w800' => ['وصلت لأقصى عدد صور (10).']]], 422);
        }
        $stem = $this->saveSizes($request, $product);
        if ($stem === null) {
            return $this->notReady();
        }

        return $this->change($product, $stem, function (array $images) use ($stem) {
            $images[] = $this->address($stem);

            return $images;
        });
    }

    /**
     * Another photo in the place of this one. The place is a number, so the page also says which photo it shows there (`seen`):
     * when the list has changed since, nothing is touched and the page gets the list as it is now.
     */
    public function replace(Request $request, Product $product, int $index)
    {
        $this->validateSizes($request, ['seen' => ['required', 'string', 'max:2048']]);
        $stem = $this->saveSizes($request, $product);
        if ($stem === null) {
            return $this->notReady();
        }

        $old = null;
        $response = $this->change($product, $stem, function (array $images, array $shown) use ($request, $product, $index, $stem, &$old) {
            if (! isset($images[$index]) || $shown[$index] !== $request->input('seen')) {
                return response()->json(['message' => 'الصور اتغيّرت من صفحة تانية، فحدّثنالك القايمة. بص عليها وجرّب تاني.', 'images' => $shown], isset($images[$index]) ? 409 : 404);
            }
            $old = $this->uploadedStem($product, $images[$index]);
            $was = $images[$index];
            $images[$index] = $this->address($stem);
            // the sizes that show this photo show the new one
            $product->sizes()->get()->filter(fn (ProductSize $z) => in_array($was, $z->images ?? [], true))
                ->each(fn (ProductSize $z) => $z->update(['images' => array_map(fn ($p) => $p === $was ? $images[$index] : $p, $z->images)]));

            return $images;
        });
        if ($old !== null) {
            $this->deleteSizes($old);
        }

        return $response;
    }

    /**
     * One of the product's photos as it is kept here, in its biggest size, for «تعديل»: the store's own photos are on another
     * address, where the dashboard's page may not read them. The path comes from the product alone.
     */
    public function file(Product $product, int $index)
    {
        $images = array_values($product->images ?? []);
        abort_unless(isset($images[$index]), 404);

        $dir = (string) config('florea.store_dir');
        $file = StorePages::photoFile($dir, $images[$index]);
        $big = preg_replace('/-800\.webp$/', '-1200.webp', $file);
        $file = realpath(is_file($big) ? $big : $file);
        $kept = array_filter([realpath($dir), realpath(Storage::disk('public')->path(''))]);
        abort_unless($file !== false && Str::startsWith($file, array_map(fn (string $root) => $root.DIRECTORY_SEPARATOR, $kept)), 404);
        abort_unless(in_array(File::mimeType($file), ['image/webp', 'image/jpeg', 'image/png'], true), 404);

        return response()->file($file, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }

    /** The picture a shared link of the product shows, for the dashboard: the same drawing as on its page. */
    public function share(Product $product, StorePages $pages)
    {
        $jpeg = $pages->productCard((string) config('florea.store_dir'), array_values($product->images ?? []));
        abort_if($jpeg === null, 404);

        return response($jpeg, 200, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=86400']);
    }

    public function reorder(Request $request, Product $product)
    {
        $images = array_values($product->images ?? []);
        $data = $request->validate(['order' => ['required', 'array'], 'order.*' => ['integer']]);
        $order = array_map('intval', $data['order']);
        $sorted = $order;
        sort($sorted);
        if ($sorted !== range(0, count($images) - 1)) {
            return response()->json(['message' => 'الترتيب مش مظبوط.', 'errors' => ['order' => ['الترتيب مش مظبوط.']]], 422);
        }

        $product->update(['images' => array_map(fn ($i) => $images[$i], $order)]);

        return response()->json(['images' => $product->imageUrls()]);
    }

    public function destroy(Product $product, int $index)
    {
        $images = array_values($product->images ?? []);
        abort_unless(isset($images[$index]), 404);

        $stem = $this->uploadedStem($product, $images[$index]);
        if ($stem !== null) {
            $this->deleteSizes($stem);
        }
        array_splice($images, $index, 1);
        $product->update(['images' => $images]);

        return response()->json(['images' => $product->imageUrls()]);
    }

    /** @param  array<string, mixed>  $more  rules beside the three files */
    private function validateSizes(Request $request, array $more = []): void
    {
        $rules = $more;
        foreach (self::SIZES as $size) {
            $rules['w'.$size] = ['required', 'file', 'mimetypes:image/webp,image/jpeg', 'max:3072', 'dimensions:max_width=1300,max_height=4000'];
        }
        $request->validate($rules, [
            'seen.*' => 'حدّث الصفحة وجرّب تاني.',
            'required' => 'لازم ترفع الصورة بالمقاسات التلاتة.',
            'mimetypes' => 'الصورة لازم تكون WebP أو JPG.',
            'dimensions' => 'الصورة مقاسها كبير. صغّرها الأول.',
            'max' => 'الصورة أكبر من 3 ميجا.',
            'uploaded' => 'الصورة ماترفعتش. جرّب تاني.',
        ]);
    }

    /** Keeps the three files under a new name and gives its disk path (without the size suffix); null, and no file left, when one cannot be made. */
    private function saveSizes(Request $request, Product $product): ?string
    {
        $stem = 'products/'.$product->id.'/'.Str::random(20);
        foreach (self::SIZES as $size) {
            $file = $request->file('w'.$size);
            $bytes = $this->asWebp($file->getRealPath(), (string) $file->getMimeType());
            if ($bytes === null || ! Storage::disk('public')->put($stem.'-'.$size.'.webp', $bytes)) {
                $this->deleteSizes($stem);

                return null;
            }
        }

        return $stem;
    }

    private function deleteSizes(string $stem): void
    {
        Storage::disk('public')->delete(array_map(fn (int $size) => $stem.'-'.$size.'.webp', self::SIZES));
    }

    private function notReady()
    {
        return response()->json(['message' => 'ماقدرناش نجهّز الصورة.', 'errors' => ['w800' => ['ماقدرناش نجهّز الصورة. جرّب صورة تانية.']]], 422);
    }

    private function address(string $stem): string
    {
        return rtrim((string) config('app.url'), '/').'/storage/'.$stem.'-800.webp';
    }

    /**
     * Saves the photo list with the product's row held, so of two changes at the same moment neither works on an old list.
     * $with gets the photos as kept and as shown, and gives the new list, or a response that refuses. Unless the list is
     * saved, the new files ($stem) are removed.
     */
    private function change(Product $product, string $stem, Closure $with)
    {
        try {
            $response = DB::transaction(function () use ($product, $with) {
                $fresh = Product::query()->lockForUpdate()->findOrFail($product->id);
                $images = $with(array_values($fresh->images ?? []), $fresh->imageUrls());
                if (! is_array($images)) {
                    return $images;
                }
                $fresh->update(['images' => $images]);

                return response()->json(['images' => $fresh->imageUrls()]);
            });
        } catch (Throwable $e) {
            $this->deleteSizes($stem);
            throw $e;
        }
        if (! $response->isOk()) {
            $this->deleteSizes($stem);
        }

        return $response;
    }

    /** Disk path (without the size suffix) when the URL is one of our own uploads for this product; null for seed or foreign paths. */
    private function uploadedStem(Product $product, string $url): ?string
    {
        $prefix = rtrim((string) config('app.url'), '/').'/storage/';
        if (! str_starts_with($url, $prefix)) {
            return null;
        }
        $rel = substr($url, strlen($prefix));
        if (! preg_match('#^products/'.preg_quote($product->id, '#').'/[A-Za-z0-9]{20}-800\.webp$#', $rel)) {
            return null;
        }

        return substr($rel, 0, -strlen('-800.webp'));
    }

    /** WebP bytes as-is, or a JPEG converted with GD; null when GD cannot do it. */
    private function asWebp(string $path, string $mime): ?string
    {
        if ($mime === 'image/webp') {
            return (string) file_get_contents($path);
        }
        if (! function_exists('imagewebp') || ! function_exists('imagecreatefromjpeg')) {
            return null;
        }
        $img = @imagecreatefromjpeg($path);
        if ($img === false) {
            return null;
        }
        ob_start();
        $ok = imagewebp($img, null, 85);
        $out = (string) ob_get_clean();
        imagedestroy($img);

        return $ok && $out !== '' ? $out : null;
    }
}
