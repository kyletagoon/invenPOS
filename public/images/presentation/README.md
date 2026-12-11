# Presentation product illustrations

Generated for this application's fictional boutique presentation catalogue. These are illustrative product images, not photographs of actual store inventory. No third-party image host or downloaded shop photographs are used.

`catalogue.svg` embeds the generated image and defines one standard SVG view per product SKU. Each product URL uses its matching `#SKU` view, so the same local asset supplies distinct pictures without duplicating the raster file 36 times. The viewport clipping is a display layout; the generated image itself is retained unchanged.

The original generated image is not needed at runtime. The embedded asset works offline through the application's normal static-file server.
