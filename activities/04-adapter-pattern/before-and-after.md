# Identify and Diagram the Adapter Pattern in Your Final Project

Project title: **InvenPOS**\
Group leader / project manager: ____________________\
Group members: ____________________\
Date: ____________________

Activity branch: `activity/adapter-pattern`\
Original code: `a4e9708`\
Adapter implementation: `cb3a875`\
Label-window prerequisite fix: `11660a7`

## Step 1: Integration point analysis

The selected integration point is **server-generated QR codes for product labels and sales receipts**. These clients need an inline SVG for a text payload at a requested pixel size. The application uses the real `bacon/bacon-qr-code` package; no mock payment provider or demonstration-only QR implementation is introduced.

Previously, `App\Services\QrCode::svg()` was a useful wrapper, but the label controller and receipt view directly selected that concrete static helper. They had no injectable target interface. The helper itself knew the library's renderer configuration, writer constructor, `writeString()` method, and XML-declaration cleanup. Substituting a renderer in the application therefore required editing callers or the concrete helper rather than replacing a bound implementation.

BaconQrCode's writer API is different from the application API: its `writeString(content, encoding, ecLevel, forcedVersion)` method does not accept the requested display size, and it returns a complete SVG document including an XML declaration. The application expects `svg(text, size)` and an inline SVG fragment. The adapter bridges that mismatch by creating a size-configured renderer/writer, delegating the encoding, and removing the declaration. QR encoding itself remains the third-party library's responsibility.

## Step 2: Adapter participant mapping

| Participant | Project implementation | Role |
|---|---|---|
| Client | `LabelController::show()` and the `pos.receipt` Blade view | Request inline SVG through the target contract; choose their existing sizes of 140 and 130 pixels respectively. |
| Target | `App\Contracts\QrSvgGenerator` | Application-facing `svg(string $text, int $size = 200): string` interface. |
| Adapter | `App\Adapters\BaconQrSvgAdapter` | Implements the target, configures the library, holds the current Writer, calls `writeString()`, and strips the XML declaration. |
| Adaptee | `BaconQrCode\Writer` | Real third-party encoder/writer with the incompatible `writeString()` API; collaborates with ImageRenderer, RendererStyle and SvgImageBackEnd. |

Laravel's `DomainServiceProvider` binds the target to the adapter. The existing `App\Services\QrCode` class remains a compatibility entry point for standalone tools that do not bootstrap Laravel. It explicitly constructs the adapter; application labels and receipts instead use the injected target. This distinction is intentional: the primary app clients are swappable through the container, while the old standalone API keeps working.

## Step 3: Structural diagram

```mermaid
classDiagram
    class LabelController {
        +show(Product product, QrSvgGenerator qr) JsonResponse
    }
    class ReceiptView {
        +render receipt SVG
    }
    class QrSvgGenerator {
        <<interface: Target>>
        +svg(string text, int size=200) string
    }
    class BaconQrSvgAdapter {
        <<Adapter>>
        -Writer writer
        +svg(string text, int size=200) string
    }
    class Writer {
        <<Adaptee: BaconQrCode>>
        +writeString(content, encoding, ecLevel, forcedVersion) string
    }
    class ImageRenderer
    class DomainServiceProvider
    LabelController --> QrSvgGenerator : uses
    ReceiptView --> QrSvgGenerator : injects and uses
    BaconQrSvgAdapter ..|> QrSvgGenerator : implements
    BaconQrSvgAdapter --> Writer : creates and holds per call
    BaconQrSvgAdapter --> ImageRenderer : configures size and SVG backend
    Writer --> ImageRenderer : delegates rendering
    DomainServiceProvider --> QrSvgGenerator : binds to adapter
```

The dashed realization arrow points from Adapter to Target. The client dependency points to the Target. The adapter holds the Writer in a property after configuring it for each call. A fresh writer is needed because the library renderer's style is immutable; this is not a cache or a second encoding implementation.

## Step 4: Code implementation — real before and after

The source snippets below are actual repository code. Complete original files are preserved in the `before` folder. The library excerpt is from the installed dependency and is not edited by this activity.

### Before: concrete static QR helper

[Full source at `a4e9708`](https://github.com/kyletagoon/invenPOS/blob/a4e9708/app/Services/QrCode.php)

```php
<?php

namespace App\Services;

use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

class QrCode
{
    /** A QR code as inline SVG, made on the server (works offline, prints sharp). */
    public static function svg(string $text, int $size = 200): string
    {
        $renderer = new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd());
        $svg = (new Writer($renderer))->writeString($text);

        // Remove the XML declaration line at the top so the SVG can sit inside a page.
        return preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg);
    }
}
```

### After: Target interface
[Full source at `cb3a875`](https://github.com/kyletagoon/invenPOS/blob/cb3a875/app/Contracts/QrSvgGenerator.php)

```php
<?php

namespace App\Contracts;

/** Encodes text as inline SVG at the requested pixel size, without an XML declaration. */
interface QrSvgGenerator
{
    public function svg(string $text, int $size = 200): string;
}
```

### After: Adapter wrapping the real Adaptee
[Full source at `cb3a875`](https://github.com/kyletagoon/invenPOS/blob/cb3a875/app/Adapters/BaconQrSvgAdapter.php)

```php
<?php

namespace App\Adapters;

use App\Contracts\QrSvgGenerator;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/** Translates the application's inline-SVG request into BaconQrCode's writer API. */
class BaconQrSvgAdapter implements QrSvgGenerator
{
    private Writer $writer;

    public function svg(string $text, int $size = 200): string
    {
        // Bacon's renderer size is immutable: configure a fresh writer for this call.
        $renderer = new ImageRenderer(new RendererStyle($size, 0), new SvgImageBackEnd);
        $this->writer = new Writer($renderer);
        $svg = $this->writer->writeString($text);

        return preg_replace('/^<\?xml.*?\?>\s*/s', '', $svg);
    }
}
```

### Adaptee API excerpt — third-party dependency

`BaconQrCode\Writer` is installed under `vendor/bacon/bacon-qr-code/src/Writer.php`. Its relevant public API is shown below; its implementation stays in the dependency. The adapter calls this real method rather than reproducing QR encoding.


```php
    public function writeString(
        string $content,
        string $encoding = Encoder::DEFAULT_BYTE_MODE_ENCODING,
        ?ErrorCorrectionLevel $ecLevel = null,
        ?Version $forcedVersion = null
    ) : string {
```

### Client before: label controller
[Full source at `a4e9708`](https://github.com/kyletagoon/invenPOS/blob/a4e9708/app/Http/Controllers/LabelController.php)

```php
<?php

namespace App\Http\Controllers;

use App\Models\Product;
use App\Services\QrCode;
use Illuminate\Http\JsonResponse;

class LabelController extends Controller
{
    /** Data for the label window on the Products page. */
    public function show(Product $product): JsonResponse
    {
        return response()->json([
            'name'  => $product->p_name,
            'price' => number_format($product->selling_price, 2),
            'sku'   => $product->sku,
            'svg'   => QrCode::svg($product->sku ?: (string) $product->id, 140),
        ]);
    }
}
```

### Client after: label controller depends on Target
[Full source at `cb3a875`](https://github.com/kyletagoon/invenPOS/blob/cb3a875/app/Http/Controllers/LabelController.php)

```php
<?php

namespace App\Http\Controllers;

use App\Contracts\QrSvgGenerator;
use App\Models\Product;
use Illuminate\Http\JsonResponse;

class LabelController extends Controller
{
    /** Data for the label window on the Products page. */
    public function show(Product $product, QrSvgGenerator $qr): JsonResponse
    {
        return response()->json([
            'name' => $product->p_name,
            'price' => number_format($product->selling_price, 2),
            'sku' => $product->sku,
            'svg' => $qr->svg($product->sku ?: (string) $product->id, 140),
        ]);
    }
}
```

### Client before and after: receipt view excerpts

Before: [Full source at `a4e9708`](https://github.com/kyletagoon/invenPOS/blob/a4e9708/resources/views/pos/receipt.blade.php)

```blade
        {!! \App\Services\QrCode::svg($sale->receipt_no, 130) !!}<br>
```

After: [Full source at `cb3a875`](https://github.com/kyletagoon/invenPOS/blob/cb3a875/resources/views/pos/receipt.blade.php)

```blade
@inject('qr', 'App\Contracts\QrSvgGenerator')
        {!! $qr->svg($sale->receipt_no, 130) !!}<br>
```

### Composition-root binding
[Full source at `cb3a875`](https://github.com/kyletagoon/invenPOS/blob/cb3a875/app/Providers/DomainServiceProvider.php)

```php
        $this->app->bind(QrSvgGenerator::class, BaconQrSvgAdapter::class);
```

### Preserved standalone compatibility helper
[Full source at `cb3a875`](https://github.com/kyletagoon/invenPOS/blob/cb3a875/app/Services/QrCode.php)

```php
<?php

namespace App\Services;

use App\Adapters\BaconQrSvgAdapter;

/** Legacy entry point for standalone tools that do not bootstrap Laravel. */
class QrCode
{
    /** @deprecated Application code should inject Contracts\QrSvgGenerator instead. */
    public static function svg(string $text, int $size = 200): string
    {
        return (new BaconQrSvgAdapter)->svg($text, $size);
    }
}
```

### Implementation explanation

The Target hides the package-specific constructor and renderer setup. The Adapter translates text/size requests into that setup, retains the current Writer, invokes the Adaptee's `writeString()`, and returns inline markup. The label controller receives the Target through method injection; the receipt receives it through Blade injection. Their payloads and display sizes are unchanged. Tests replace only the Target to prove that both clients can operate without choosing the BaconQrCode implementation themselves.

The old helper's size default remains 200 pixels. The adapter preserves zero library margin, SVG rendering, encoding/error-correction defaults, and removal of the XML declaration. The app's SKU/receipt-number payloads remain the same; unsupported payload errors still propagate from the library instead of silently creating a blank code. No new format, payment-verification feature, or scanner algorithm is added.

## Step 5: Architectural benefit reflection

The Adapter pattern reduces coupling at the QR integration boundary. Product-label and receipt clients depend on an application-owned contract, while the adapter owns the concrete library configuration and output conversion. A different SVG QR library could be connected by implementing the same target and changing the binding, without rewriting those clients. The standalone compatibility helper is deliberately kept at the concrete composition boundary for existing command-line tools.

This supports OCP because another generator can extend the application through the target contract and registration, and supports DIP because the primary clients request an abstraction. It also improves testability: tests can supply a small fake implementation to verify client payloads/sizes, while separate tests exercise the real adapter and decoder. The existing helper already hid some library details; the concrete improvement is adding an injectable boundary and moving the real application clients onto it. This activity demonstrates architecture and compatibility, not a performance improvement.

## Verification and related QA fix

- Full PHP suite: **145 tests, 1,127 assertions passed** (135 existing tests plus 10 new adapter cases).
- New tests verify the real inline SVG at 130/140/200/290 pixels, requested dimensions/viewBox, absence of XML declaration, reuse at different sizes, the empty-payload error, standalone helper compatibility, label SKU/ID fallback, default binding, and replacement of the target in both label and receipt clients.
- Five supported SKU/receipt payload-and-size combinations were rendered separately by the original helper at `a4e9708` and the new adapter: the SVG outputs matched byte for byte.
- Browser checks decode actual label-window and receipt-page SVGs with the shipped jsQR decoder and recover the expected SKU and receipt number. Label copy validation and two-label print markup also pass; the print call is stubbed, not sent to a physical printer.
- The existing scanner regression passes its synthetic small/edge/inverted QR, native-miss, worker/main-thread fallback, photo fallback, highlight and cleanup checks. This is not a physical webcam-focus test.
- Changed-file Pint, Blade compilation, production asset build and application-source diff checks passed. No migrations or caching changes are included.

**Existing UI defect found during verification:** `openLabelModal()` and `printLabel()` referenced `labelCopies`, but the HTML had no such element. Opening the label preview failed before reaching the modal. Commit `11660a7` restores the Number of labels field (default 1, required positive integer) and validates it before printing. This small prerequisite fix is separate from the adapter implementation commit. The original product view is included in `before` for comparison.

## Step 6: Submission and repository links

This document contains the integration analysis, four-participant mapping table, labeled structural diagram, real Target/Adapter/Adaptee/client code, and the two-paragraph benefit reflection required by the activity PDF. Fill in your actual names/date before submission. The Word version contains editable answer text, tables and code; the diagram is an embedded image.

Branch: `activity/adapter-pattern`. At preparation time, the preceding SOLID activity is still in PR #59, so this branch is based on that activity and its PR targets `activity/solid-refactoring` to show only the Adapter work. Merge the earlier activity first; this PR can then target main. Main is not pushed directly. The separate Observer and three-pattern activities remain pending.
