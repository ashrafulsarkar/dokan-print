/**
 * Prepares the background-removal model the shop's PC runs (photo-engine/matting.ts):
 * BiRefNet-lite (MIT), downloaded once from a pinned revision into public/models.
 * It is ~114 MB, over GitHub's file limit, so it is built here instead of committed.
 *
 * The published ONNX file cannot run in a browser: it needs ~6.5 GB of memory and more GPU
 * buffers per step than WebGPU allows. Two parts are rewritten; the answer stays the same:
 * - cutting the photo into patches (1024 Splits + Concat) → Reshape + Transpose;
 * - deformable convolutions (4 huge GatherNDs each) → GridSample + Conv, a few kernel
 *   points at a time.
 */
import { createHash } from 'node:crypto';
import {
    existsSync,
    mkdirSync,
    readFileSync,
    renameSync,
    writeFileSync,
} from 'node:fs';
import { dirname } from 'node:path';
import { fileURLToPath } from 'node:url';

const SOURCE =
    'https://huggingface.co/onnx-community/BiRefNet_lite-ONNX/resolve/de15b22ba131738a16dff04aab8bdf8dc32e3ac1/onnx/model_fp16.onnx';
const SOURCE_SHA256 =
    'd39b897ceb16ae654c1731f3dba0cf9b368d9cae74b5a57459b455cc8bfec402';
/** Same name as DEFAULT_PATHS.matting. Rename it when the content changes: it is cached. */
const TARGET = fileURLToPath(
    new URL('../public/models/birefnet-lite-v1.onnx', import.meta.url),
);
const TARGET_SHA256 =
    '48ef5db74d2e95ee38a5ecba490f161c8456535dff1f0e9af06099602b717860';
/** Kernel points of a deformable convolution handled at once (memory vs. steps). */
const POINTS = 7;

const FLOAT = 1;
const INT64 = 7;
const FLOAT16 = 10;

const sha256 = (data) => createHash('sha256').update(data).digest('hex');

async function rewrite(source) {
    const { onnx } = (await import('onnx-proto')).default;
    const model = onnx.ModelProto.decode(source);
    const graph = model.graph;
    const initializers = new Map(graph.initializer.map((t) => [t.name, t]));
    const producer = new Map();
    const byName = new Map();

    for (const node of graph.node) {
        byName.set(node.name, node);
        node.output.forEach((o) => producer.set(o, node));
    }

    const tensor = (name) => {
        const node = producer.get(name);

        return node?.opType === 'Identity'
            ? tensor(node.input[0])
            : (initializers.get(name) ?? node.attribute[0].t);
    };
    const dims = (name) => tensor(name).dims.map(Number);
    const ints = (name) => {
        const t = tensor(name);

        return t.int64Data.length
            ? t.int64Data.map(Number)
            : [...new BigInt64Array(Uint8Array.from(t.rawData).buffer)].map(
                  Number,
              );
    };
    const check = (ok, what) => {
        if (!ok) {
            throw new Error(`unexpected model layout: ${what}`);
        }
    };

    const addTensor = (name, dataType, shape, rawData) => {
        graph.initializer.push(
            onnx.TensorProto.create({ name, dataType, dims: shape, rawData }),
        );

        return name;
    };
    const int64 = (name, v) =>
        addTensor(
            name,
            INT64,
            [v.length],
            Buffer.from(new BigInt64Array(v.map(BigInt)).buffer),
        );
    const float = (name, v) =>
        addTensor(
            name,
            FLOAT,
            [v.length],
            Buffer.from(new Float32Array(v).buffer),
        );
    const attribute = ([name, v]) =>
        onnx.AttributeProto.create(
            Array.isArray(v)
                ? { name, type: 7, ints: v }
                : typeof v === 'string'
                  ? { name, type: 3, s: Buffer.from(v) }
                  : { name, type: 2, i: v },
        );

    /** Puts new nodes where `old` was. `add` returns the name of the node's output. */
    const replace = (old, build) => {
        const nodes = [];
        build((opType, input, output, attributes = {}) => {
            nodes.push(
                onnx.NodeProto.create({
                    opType,
                    name: `${output}_node`,
                    input,
                    output: [output],
                    attribute: Object.entries(attributes).map(attribute),
                }),
            );

            return output;
        });
        graph.node.splice(graph.node.indexOf(old), 1, ...nodes);
    };

    // 1. Photo [c, n·h, n·w] → patches [1, n·n·c, h, w], column by column.
    const concats = graph.node.filter(
        (n) => n.opType === 'Concat' && n.input.length >= 16,
    );
    check(concats.length === 4, 'patch steps');
    concats.forEach((concat, index) => {
        const n = Math.sqrt(concat.input.length);
        const rows = producer.get(producer.get(concat.input[0]).input[0]);
        const columns = producer.get(rows.input[0]);
        concat.input.forEach((name, i) => {
            const piece = producer.get(name).input[0];
            const split = producer.get(piece);
            check(
                split.output[i % n] === piece &&
                    columns.output[Math.floor(i / n)] === split.input[0],
                'patch order',
            );
        });
        const [w] = ints(columns.input[1]);
        const [h] = ints(rows.input[1]);
        const p = `patches${index}`;

        replace(concat, (add) => {
            const cut = add(
                'Reshape',
                [columns.input[0], int64(`${p}_grid`, [-1, n, h, n, w])],
                `${p}_cut`,
            );
            const ordered = add('Transpose', [cut], `${p}_ordered`, {
                perm: [3, 1, 0, 2, 4],
            });
            add(
                'Reshape',
                [ordered, int64(`${p}_shape`, [1, -1, h, w])],
                concat.output[0],
            );
        });
    });

    // 2. Deformable convolutions: sample the kernel points, then weigh and add them.
    const deformable = graph.node.filter((n) =>
        n.name.endsWith('/atrous_conv/Conv'),
    );
    check(deformable.length === 20, 'deformable convolutions');
    deformable.forEach((conv, index) => {
        const node = (name) => byName.get(conv.name.slice(0, -4) + name);
        const weight = tensor(conv.input[1]);
        const [outC, inC, kh, kw] = dims(conv.input[1]);
        const points = kh * kw;
        const add0 = node('Add');
        const base = add0.input.find((i) => i !== node('Reshape').output[0]);
        const [, , count, , h, w] = dims(base);
        const pad = ints(node('Pad').input[1])[2];
        check(
            count === points &&
                weight.dataType === FLOAT16 &&
                conv.input.length === 2,
            conv.name,
        );
        const image = node('Pad').input[0];
        const strength = node('Mul').output[0];
        const raw = Buffer.from(weight.rawData);
        const bytes = 2;
        const p = `deform${index}`;

        replace(conv, (add) => {
            // Positions [1, 1, points, (y, x), h, w] in the padded image →
            // (x, y) in −1…1 of the image itself, as GridSample wants them.
            const full = add('Cast', [add0.output[0]], `${p}_float`, {
                to: FLOAT,
            });
            const flat = add(
                'Reshape',
                [full, int64(`${p}_flat_shape`, [points, 2, h, w])],
                `${p}_flat`,
            );
            const last = add('Transpose', [flat], `${p}_last`, {
                perm: [0, 2, 3, 1],
            });
            const xy = add(
                'Gather',
                [last, int64(`${p}_swap`, [1, 0])],
                `${p}_xy`,
                { axis: 3 },
            );
            const scaled = add(
                'Mul',
                [xy, float(`${p}_scale`, [2 / (w - 1), 2 / (h - 1)])],
                `${p}_scaled`,
            );
            const grid = add(
                'Sub',
                [
                    scaled,
                    float(`${p}_shift`, [
                        1 + (2 * pad) / (w - 1),
                        1 + (2 * pad) / (h - 1),
                    ]),
                ],
                `${p}_grid`,
            );
            let total = null;

            for (let from = 0; from < points; from += POINTS) {
                const n = Math.min(POINTS, points - from);
                const u = `${p}_${from}`;
                const part = (name, axis, label) =>
                    add(
                        'Slice',
                        [
                            name,
                            int64(`${u}_${label}_from`, [from]),
                            int64(`${u}_${label}_to`, [from + n]),
                            int64(`${u}_${label}_axis`, [axis]),
                        ],
                        `${u}_${label}`,
                    );
                const where = add(
                    'Cast',
                    [
                        add(
                            'Reshape',
                            [
                                part(grid, 0, 'grid'),
                                int64(`${u}_where_shape`, [1, n * h, w, 2]),
                            ],
                            `${u}_where_float`,
                        ),
                    ],
                    `${u}_where`,
                    { to: FLOAT16 },
                );
                const sampled = add(
                    'GridSample',
                    [image, where],
                    `${u}_sampled`,
                    {
                        align_corners: 1,
                        mode: 'bilinear',
                        padding_mode: 'zeros',
                    },
                );
                const factor = add(
                    'Reshape',
                    [
                        part(strength, 1, 'strength'),
                        int64(`${u}_factor_shape`, [1, 1, n * h, w]),
                    ],
                    `${u}_factor`,
                );
                const values = add(
                    'Reshape',
                    [
                        add('Mul', [sampled, factor], `${u}_weighed`),
                        int64(`${u}_values_shape`, [1, inC, n, h * w]),
                    ],
                    `${u}_values`,
                );
                const slice = Buffer.alloc(outC * inC * n * bytes);

                for (let j = 0; j < outC * inC; j++) {
                    raw.copy(
                        slice,
                        j * n * bytes,
                        (j * points + from) * bytes,
                        (j * points + from + n) * bytes,
                    );
                }

                const sum = add(
                    'Conv',
                    [
                        values,
                        addTensor(
                            `${u}_weight`,
                            FLOAT16,
                            [outC, inC, n, 1],
                            slice,
                        ),
                    ],
                    `${u}_sum`,
                    { kernel_shape: [n, 1] },
                );
                total = total ? add('Add', [total, sum], `${u}_total`) : sum;
            }

            add(
                'Reshape',
                [total, int64(`${p}_shape`, [1, outC, h, w])],
                conv.output[0],
            );
        });
    });

    // Drop everything nothing reads any more.
    graph.node.forEach((n) => n.output.forEach((o) => producer.set(o, n)));
    const live = new Set();
    const queue = graph.output.map((o) => o.name);

    while (queue.length) {
        const node = producer.get(queue.pop());

        if (node && !live.has(node)) {
            live.add(node);
            queue.push(...node.input);
        }
    }

    graph.node = graph.node.filter((n) => live.has(n));
    const used = new Set(graph.node.flatMap((n) => n.input));
    graph.initializer = graph.initializer.filter((t) => used.has(t.name));

    return onnx.ModelProto.encode(model).finish();
}

async function main() {
    if (existsSync(TARGET) && sha256(readFileSync(TARGET)) === TARGET_SHA256) {
        return;
    }

    console.log('[matting-model] downloading BiRefNet-lite (115 MB, once)…');
    const res = await fetch(SOURCE);

    if (!res.ok) {
        throw new Error(`download failed: HTTP ${res.status}`);
    }

    const source = Buffer.from(await res.arrayBuffer());

    if (sha256(source) !== SOURCE_SHA256) {
        throw new Error('downloaded file has the wrong checksum');
    }

    const result = await rewrite(source);

    if (sha256(result) !== TARGET_SHA256) {
        throw new Error(`rewritten model differs: ${sha256(result)}`);
    }

    mkdirSync(dirname(TARGET), { recursive: true });
    writeFileSync(`${TARGET}.part`, result);
    renameSync(`${TARGET}.part`, TARGET);
    console.log('[matting-model] ready');
}

main().catch((e) => {
    console.error('[matting-model]', e.message);

    // A deploy must not go out without the model; local work can go on (the photo engine
    // then uses its small model).
    if (process.env.CI) {
        process.exitCode = 1;
    }
});
