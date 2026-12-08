<?php

namespace App\Services;

/**
 * Checks an uploaded 3D model before it is stored. Binary glTF (.glb) only: it must be a complete, self-contained
 * glTF 2.0 file. A model that points at other files or URLs, uses an unsupported extension, or is too heavy is refused.
 */
class GlbInspector
{
    /** Extensions a viewer without extra decoders can read. Draco and Meshopt compression need decoders we do not ship. */
    public const ALLOWED_EXTENSIONS = ['KHR_materials_unlit', 'KHR_texture_transform', 'KHR_materials_emissive_strength', 'KHR_mesh_quantization', 'KHR_materials_clearcoat', 'KHR_materials_sheen', 'KHR_materials_specular', 'KHR_materials_ior', 'KHR_materials_transmission', 'KHR_materials_volume'];

    /** @return array{triangles:int, images:int, meshes:int} @throws \DomainException with a message safe to show staff */
    public function inspect(string $path, int $maxBytes, int $maxTriangles): array
    {
        $size = @filesize($path);
        if ($size === false || $size < 28) throw new \DomainException('That file is empty or too small to be a 3D model.');
        if ($size > $maxBytes) throw new \DomainException('The model is '.round($size / 1048576, 1).' MB; the limit is '.round($maxBytes / 1048576).' MB. Reduce its textures and polygons and try again.');

        $h = fopen($path, 'rb');
        try {
            $head = fread($h, 12);
            if (strlen($head) < 12 || substr($head, 0, 4) !== 'glTF') throw new \DomainException('This is not a binary glTF (.glb) file.');
            $v = unpack('Vversion/Vlength', substr($head, 4, 8));
            if ($v['version'] !== 2) throw new \DomainException('Only glTF 2.0 models are supported.');
            if ($v['length'] !== $size) throw new \DomainException('The file is damaged or incomplete (its length does not match).');

            $c = unpack('Vlen/Vtype', (string) fread($h, 8));
            if (($c['type'] ?? 0) !== 0x4E4F534A) throw new \DomainException('The file structure is not valid glTF.');
            if ($c['len'] > 6 * 1048576 || $c['len'] < 2) throw new \DomainException('The model description is unreasonably large or empty.');
            $json = json_decode((string) fread($h, $c['len']), true, 64);
        } finally { fclose($h); }

        if (! is_array($json)) throw new \DomainException('The model description could not be read.');
        if (($json['asset']['version'] ?? null) !== '2.0') throw new \DomainException('Only glTF 2.0 models are supported.');
        foreach ((array) ($json['extensionsRequired'] ?? []) as $ext) if (! in_array($ext, self::ALLOWED_EXTENSIONS, true)) throw new \DomainException("This model needs the '$ext' extension, which the showroom cannot display. Export it without compression (no Draco or Meshopt).");
        foreach (['buffers', 'images'] as $k) foreach ((array) ($json[$k] ?? []) as $item) if (isset($item['uri'])) throw new \DomainException('The model refers to an external file or address. Export it as a single self-contained .glb.');
        $images = count((array) ($json['images'] ?? []));
        if ($images > 12) throw new \DomainException("The model has $images textures; the limit is 12.");
        $meshes = (array) ($json['meshes'] ?? []);
        if (! $meshes) throw new \DomainException('The model contains no geometry.');

        $accessors = (array) ($json['accessors'] ?? []);
        $perMesh = [];
        foreach ($meshes as $i => $m) {
            $t = 0;
            foreach ((array) ($m['primitives'] ?? []) as $p) {
                $mode = (int) ($p['mode'] ?? 4);
                if ($mode < 4) continue;                                                // points and lines have no surface
                $count = isset($p['indices']) ? (int) ($accessors[$p['indices']]['count'] ?? 0) : (int) ($accessors[$p['attributes']['POSITION'] ?? -1]['count'] ?? 0);
                $t += $mode === 4 ? intdiv($count, 3) : max(0, $count - 2);
            }
            $perMesh[$i] = $t;
        }
        $triangles = 0; $used = 0;
        foreach ((array) ($json['nodes'] ?? []) as $n) if (isset($n['mesh'])) { $triangles += $perMesh[$n['mesh']] ?? 0; $used++; }
        if (! $used) $triangles = array_sum($perMesh);
        if ($triangles > $maxTriangles) throw new \DomainException('The model has '.number_format($triangles).' triangles; the limit is '.number_format($maxTriangles).'. Simplify it before uploading.');

        return ['triangles' => $triangles, 'images' => $images, 'meshes' => count($meshes)];
    }
}
