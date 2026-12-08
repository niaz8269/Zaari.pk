<?php

namespace Tests\Feature\Showroom;

/** Builds a tiny, valid binary glTF 2.0 file (a cube: 12 triangles) so uploads can be tested without shipping a binary fixture. */
trait BuildsGlb
{
    protected function glb(array $json = [], ?int $declaredLength = null, string $magic = 'glTF'): string
    {
        $pos = ''; foreach ([[-1, -1, -1], [1, -1, -1], [1, 1, -1], [-1, 1, -1], [-1, -1, 1], [1, -1, 1], [1, 1, 1], [-1, 1, 1]] as $v) $pos .= pack('g3', ...$v);
        $idx = ''; foreach ([0, 1, 2, 0, 2, 3, 4, 6, 5, 4, 7, 6, 0, 4, 5, 0, 5, 1, 1, 5, 6, 1, 6, 2, 2, 6, 7, 2, 7, 3, 3, 7, 4, 3, 4, 0] as $i) $idx .= pack('v', $i);
        $bin = $pos.$idx;                                                                           // 96 + 72 = 168 bytes
        $base = ['asset' => ['version' => '2.0'], 'scene' => 0, 'scenes' => [['nodes' => [0]]], 'nodes' => [['mesh' => 0]],
            'meshes' => [['primitives' => [['attributes' => ['POSITION' => 0], 'indices' => 1]]]],
            'accessors' => [['bufferView' => 0, 'componentType' => 5126, 'count' => 8, 'type' => 'VEC3', 'min' => [-1, -1, -1], 'max' => [1, 1, 1]], ['bufferView' => 1, 'componentType' => 5123, 'count' => 36, 'type' => 'SCALAR']],
            'bufferViews' => [['buffer' => 0, 'byteOffset' => 0, 'byteLength' => 96], ['buffer' => 0, 'byteOffset' => 96, 'byteLength' => 72]], 'buffers' => [['byteLength' => 168]]];
        $doc = array_replace_recursive($base, $json);
        foreach ($json as $k => $v) if (is_array($v) && array_is_list($v)) $doc[$k] = $v;            // lists replace, they do not merge
        $j = json_encode($doc); $j .= str_repeat(' ', (4 - strlen($j) % 4) % 4);
        $total = 12 + 8 + strlen($j) + 8 + strlen($bin);

        return $magic.pack('V', 2).pack('V', $declaredLength ?? $total).pack('V', strlen($j)).'JSON'.$j.pack('V', strlen($bin)).'BIN'."\0".$bin;
    }
}
