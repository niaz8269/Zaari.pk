# ZAARI 3D Asset Guidelines

How to prepare genuine 3D shoe models for the virtual store, and what the system accepts. Photographs are never presented as 3D models: a product without a model shows its real photographs, and the "View in 3D" button appears only when an approved model has been uploaded for it.

## What the system accepts

| Rule | Value | Why |
|---|---|---|
| Format | **Binary glTF 2.0 (`.glb`)** only | One self-contained file. `.gltf` can point at other files or addresses, so it is refused. |
| Size | up to **15 MB** (`SHOWROOM_MODEL_MAX_MB` / `config/showroom.php`) | Fast loading on mobile networks. |
| Geometry | up to **150,000 triangles** | Keeps phones smooth. Aim for 20,000–60,000 for a shoe. |
| Textures | up to **12** embedded images | Fewer is faster. |
| References | none | No external buffers, images or URLs. |
| Compression | **no Draco, no Meshopt** | The showroom ships no decoders; export uncompressed (or quantised: `KHR_mesh_quantization` is allowed). |
| Allowed extensions | `KHR_materials_unlit`, `KHR_texture_transform`, `KHR_materials_emissive_strength`, `KHR_mesh_quantization`, `KHR_materials_clearcoat`, `KHR_materials_sheen`, `KHR_materials_specular`, `KHR_materials_ior`, `KHR_materials_transmission`, `KHR_materials_volume` | Anything else marked as required is refused. |

Every upload is checked before it is stored: file extension, the `glTF` header, version 2, a declared length equal to the real length, a readable description block, no external references, only allowed required extensions, at least one mesh, and the triangle count worked out from the file. A refused upload says why. Accepted files are stored under a random name (never the uploaded name), with a SHA-256 checksum, and are never executed on the server.

## Making a good shoe model (Blender)

1. **Scale and orientation.** Any units are fine: the viewer scales the model to fit and centres it. Keep the shoe upright with the toe pointing along one axis and the sole at the bottom.
2. **Polygon budget.** Retopologise or decimate: 20k–60k triangles. Remove hidden faces (inside the sole, under the tongue).
3. **Materials.** Use the Principled BSDF only: Base Colour, Roughness, Metallic, Normal (tangent space). One material per distinct surface (leather, mesh, rubber, laces) and no more than 6 in total. Avoid procedural nodes: they do not export.
4. **Textures.** 1024 × 1024 is enough for most shoes; 2048 for the main upper at most. Pack roughness and metallic into one image (glTF's metallic-roughness texture). Fewer, shared texture sheets beat many small ones. Save as JPEG for colour and PNG for data maps.
5. **Wear and defects.** For pre-owned pairs, model what the buyer will receive: bake real scuffs and creases into the textures from photographs. Describe condition honestly in the product text and grade as usual.
6. **Export.** File ▸ Export ▸ glTF 2.0. Format **glTF Binary (.glb)**. Tick *Apply Modifiers*, *+Y Up*, *Materials: Export*, *Images: Automatic*. **Untick Compression (Draco).** Do not tick *Lighting Mode* extras you do not need; no cameras, no lights, no animations.
7. **Check.** Re-import the .glb into Blender, or open it in any glTF viewer. Upload it: the admin screen shows the triangle count and size.

## Scanned models

Photogrammetry scans are usually far too heavy. Decimate to the budget, bake the high-resolution detail into a normal map and the colour into one 2048 texture, then export as above.

## Hotspots

A hotspot is a labelled point on the model (for example "Leather upper", "Sole wear"). In the admin, enter a short label and its X, Y, Z position in the model's own space. After loading, the viewer scales the model so its largest side is 2 units long and centres it, so positions run from about −1 to +1. Open the model in the store to check each point; adjust and save. Up to 8 hotspots per model; labels are plain text up to 40 characters.

## How visitors see it

"View in 3D" replaces the photo area in the product panel with the viewer: drag to rotate, scroll or pinch to zoom, right-drag (or two fingers) to pan, arrow keys to rotate, **Reset view**, optional **Auto-rotate** (off by default and never with reduced motion), and three lighting presets (Studio, Warm, Cool). **Back to photos** returns to the gallery. The viewer code loads only when someone presses the button and everything is released when the panel closes. If a model fails to load, the photographs stay.

## Performance guidance

- A phone should load a model in a few seconds: keep total size under 5 MB where you can.
- One heavy model is fine; the showroom never loads models in the background, only the one a visitor opens.
- If the model looks dark, increase Base Colour brightness in the textures rather than adding lights: the viewer supplies image-based lighting and a key light.

## Housekeeping

Replace a model by uploading a new file for the same product (the old file is deleted). **Delete model** removes the file; the product keeps its photographs. **Shown to visitors** hides a model without deleting it.
