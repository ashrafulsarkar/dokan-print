<script setup lang="ts">
import { PhotoEngine } from '@engine';
import type { PresetRules } from '@engine/types';
import { listen } from '@tauri-apps/api/event';
import { getCurrentWindow } from '@tauri-apps/api/window';
import { onMounted, onUnmounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { api, toBase64 } from '../api';
import type { CounterFile } from '../api';

/**
 * Counter window (§9.7): files from the DokanPrint folder, pre-filled with the shop's
 * defaults. Photos go through the same Photo Engine as the dashboard, with the
 * models loaded from the shop's server.
 */
interface Row extends CounterFile {
    presetId: number | null;
    copies: number;
    color: boolean;
    preview: string | null;
    photo: Record<string, unknown> | null;
    preparing: boolean;
}

const { t } = useI18n();
const rows = ref<Row[]>([]);
const presets = ref<PresetRules[]>([]);
const defaults = ref<Record<string, number | boolean | string | null>>({});
const form = reactive({ name: '', phone: '', note: '' });
const busy = ref(false);
const error = ref('');
const done = ref<number | null>(null);
let engine: PhotoEngine | null = null;

async function load() {
    error.value = '';
    const status = await api.status();
    const base = status.server_url.replace(/\/+$/, '');
    engine ??= new PhotoEngine({
        wasmBase: `${base}/mediapipe/wasm`,
        faceModel: `${base}/models/blaze_face_short_range.tflite`,
        segmenterModel: `${base}/models/selfie_segmenter.tflite`,
        precise: {
            ort: `${base}/vendor/ort/ort.js`,
            matting: `${base}/models/birefnet-lite-v1.onnx`,
        },
    });

    try {
        const d = await api.counterDefaults();
        presets.value = d.presets as PresetRules[];
        defaults.value = d.defaults as typeof defaults.value;
    } catch (e) {
        error.value = String(e);
    }

    const files = await api.counterFiles();
    const known = new Set(rows.value.map((r) => r.path));
    for (const f of files.filter((f) => !known.has(f.path))) {
        const row = reactive<Row>({
            ...f,
            presetId: (defaults.value.photo_preset_id as number) ?? presets.value[0]?.id ?? null,
            copies: Number(f.kind === 'photo' ? defaults.value.photo_copies : defaults.value.doc_copies) || 1,
            color: f.kind === 'photo' ? true : Boolean(defaults.value.doc_color),
            preview: null,
            photo: null,
            preparing: false,
        });
        rows.value.push(row);
        if (row.kind === 'photo') {
            void processPhoto(row);
        }
    }
    rows.value = rows.value.filter((r) => files.some((f) => f.path === r.path));
}

async function processPhoto(row: Row) {
    const preset = presets.value.find((p) => p.id === row.presetId);
    if (!preset || !engine) return;
    row.preparing = true;
    try {
        const blob = new Blob([await api.readCounterFile(row.path)]);
        const result = await engine.process(blob, preset, { processedOn: 'agent' });
        if (result) {
            row.preview = URL.createObjectURL(result.final);
            row.photo = {
                straightened: await toBase64(result.straightened),
                mask: result.mask ? await toBase64(result.mask) : null,
                final: await toBase64(result.final),
                thumb: await toBase64(result.thumb),
                params: result.params,
                warnings: result.warnings,
            };
            engine.forget(result.key);
        } else {
            row.photo = null; // the dashboard will process the original
        }
    } finally {
        row.preparing = false;
    }
}

async function submit(print: boolean) {
    busy.value = true;
    error.value = '';
    try {
        const order = await api.counterSubmit({
            items: rows.value.map((r) => ({
                path: r.path,
                kind: r.kind,
                preset_id: r.kind === 'photo' ? r.presetId : null,
                copies: r.copies,
                color: r.kind === 'photo' ? null : r.color,
                photo: r.photo,
            })),
            name: form.name || null,
            phone: form.phone || null,
            note: form.note || null,
            print,
        });
        done.value = order.token_no;
        rows.value = [];
        Object.assign(form, { name: '', phone: '', note: '' });
    } catch (e) {
        error.value = String(e);
    } finally {
        busy.value = false;
    }
}

let unlisten: (() => void) | null = null;
onMounted(async () => {
    await load();
    unlisten = await listen('counter-changed', () => {
        done.value = null;
        void load();
    });
});
onUnmounted(() => unlisten?.());
</script>

<template>
    <main>
        <h1>{{ t('counter.title') }}</h1>
        <p v-if="done !== null" class="ok" style="font-size: 18px">{{ t('counter.done', { token: done }) }}</p>
        <p v-if="!rows.length && done === null" class="muted">{{ t('counter.empty') }}</p>

        <div v-if="rows.length" class="card">
            <table>
                <tr>
                    <th />
                    <th>{{ t('counter.file') }}</th>
                    <th>{{ t('counter.size') }}</th>
                    <th>{{ t('counter.copies') }}</th>
                    <th>{{ t('counter.color') }}</th>
                </tr>
                <tr v-for="r in rows" :key="r.path">
                    <td><img v-if="r.preview" :src="r.preview" class="thumb" alt="" /><span v-else>{{ r.kind === 'photo' ? '🧑' : '📄' }}</span></td>
                    <td>
                        {{ r.name }}
                        <div v-if="r.preparing" class="muted">{{ t('counter.preparing') }}</div>
                    </td>
                    <td>
                        <select v-if="r.kind === 'photo'" v-model="r.presetId" @change="processPhoto(r)">
                            <option v-for="p in presets" :key="p.id" :value="p.id">{{ p.name }}</option>
                        </select>
                        <span v-else class="muted">{{ t('counter.document') }}</span>
                    </td>
                    <td><input v-model.number="r.copies" type="number" min="1" max="500" style="width: 70px" /></td>
                    <td><input v-if="r.kind === 'document'" v-model="r.color" type="checkbox" style="width: auto" /></td>
                </tr>
            </table>
        </div>

        <div v-if="rows.length" class="card" style="display: grid; gap: 8px">
            <div class="row">
                <label class="grow">{{ t('counter.name') }}<input v-model="form.name" maxlength="100" /></label>
                <label class="grow">{{ t('counter.phone') }}<input v-model="form.phone" maxlength="20" /></label>
            </div>
            <label>{{ t('counter.note') }}<input v-model="form.note" maxlength="1000" /></label>
        </div>

        <p v-if="error" class="error">{{ error }}</p>
        <div class="row">
            <button @click="getCurrentWindow().close()">{{ t('counter.close') }}</button>
            <span class="grow" />
            <button v-if="rows.length" :disabled="busy || rows.some((r) => r.preparing)" @click="submit(false)">{{ busy ? t('counter.sending') : t('counter.create') }}</button>
            <button v-if="rows.length" class="primary" :disabled="busy || rows.some((r) => r.preparing)" @click="submit(true)">{{ t('counter.create_print') }}</button>
        </div>
    </main>
</template>
