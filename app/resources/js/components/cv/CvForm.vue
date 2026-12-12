<script setup lang="ts">
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { csrfToken } from '@/lib/chunkedUpload';
import type { CvData } from '@/lib/cv';
import { cvFormData } from '@/lib/cv';

/**
 * The CV builder form (Phase 5), shared by the customer page and the dashboard.
 * Fields are grouped; lists (education, jobs, references) grow with "+ যোগ করুন".
 */
const cv = defineModel<CvData>({ required: true });
const photo = defineModel<File | null>('photo', { default: null });
const props = defineProps<{
    previewUrl: string;
    errors: Record<string, string>;
}>();
const { t } = useI18n();

const templates = ['classic', 'modern', 'compact'] as const;
const personal = [
    'father',
    'mother',
    'dob',
    'nid',
    'gender',
    'religion',
    'marital',
    'nationality',
] as const;
const previewing = ref(false);
const previewError = ref('');
const photoName = ref('');

function onPhoto(event: Event) {
    const file = (event.target as HTMLInputElement).files?.[0] ?? null;
    photo.value = file;
    photoName.value = file?.name ?? '';
}

function addEducation() {
    cv.value.education.push({
        exam: '',
        institute: '',
        board: '',
        year: '',
        result: '',
    });
}

function addJob() {
    cv.value.experience.push({
        title: '',
        org: '',
        from: '',
        to: '',
        details: '',
    });
}

function addReference() {
    cv.value.references.push({ name: '', details: '' });
}

/** Rows the person left empty are not sent (the server would ask for their title). */
function trimmed(): CvData {
    return {
        ...cv.value,
        education: cv.value.education.filter((e) => e.exam.trim()),
        experience: cv.value.experience.filter((e) => e.title.trim()),
        references: cv.value.references.filter((r) => r.name.trim()),
    };
}

async function preview() {
    previewing.value = true;
    previewError.value = '';
    // Open the tab now (a popup after await is blocked on phones), fill it when ready.
    const tab = window.open('', '_blank');

    try {
        const res = await fetch(props.previewUrl, {
            method: 'POST',
            headers: {
                Accept: 'application/json, application/pdf',
                'X-Requested-With': 'XMLHttpRequest',
                'X-XSRF-TOKEN': csrfToken() ?? '',
            },
            credentials: 'same-origin',
            body: cvFormData(trimmed(), photo.value),
        });

        if (!res.ok) {
            const data = await res.json().catch(() => ({}));
            previewError.value =
                (data.errors
                    ? (Object.values(data.errors)[0] as string[])[0]
                    : null) ?? t('cv.preview_failed');
            tab?.close();

            return;
        }

        const url = URL.createObjectURL(await res.blob());

        if (tab) {
            tab.location.href = url;
        } else {
            window.location.href = url;
        }
    } catch {
        previewError.value = t('cv.preview_failed');
        tab?.close();
    } finally {
        previewing.value = false;
    }
}

defineExpose({ trimmed });

const input = 'mt-1 w-full rounded-lg border p-2 text-base dark:bg-slate-800';
const err = (key: string) => props.errors[key] ?? props.errors['cv.' + key];
</script>

<template>
    <div class="space-y-5 text-left">
        <!-- Template and language -->
        <section>
            <h2 class="mb-2 font-semibold">{{ t('cv.template') }}</h2>
            <div class="grid grid-cols-3 gap-2">
                <button
                    v-for="tpl in templates"
                    :key="tpl"
                    type="button"
                    class="rounded-lg border p-2 text-sm"
                    :class="
                        cv.template === tpl
                            ? 'border-teal-700 bg-teal-50 font-semibold dark:bg-teal-950'
                            : 'bg-white dark:bg-slate-900'
                    "
                    :data-test="'cv-template-' + tpl"
                    @click="cv.template = tpl"
                >
                    <span
                        class="mb-1 block h-10 rounded"
                        :class="{
                            'border-b-4 border-slate-800 bg-slate-100':
                                tpl === 'classic',
                            'bg-teal-700': tpl === 'modern',
                            'border-y-2 border-blue-900 bg-white':
                                tpl === 'compact',
                        }"
                    />
                    {{ t('cv.tpl_' + tpl) }}
                </button>
            </div>
            <div class="mt-2 flex gap-2 text-sm">
                <span>{{ t('cv.language') }}:</span>
                <label
                    ><input v-model="cv.language" type="radio" value="bn" />
                    বাংলা</label
                >
                <label
                    ><input v-model="cv.language" type="radio" value="en" />
                    English</label
                >
            </div>
        </section>

        <!-- Basics -->
        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('cv.basics') }}</h2>
            <label class="block text-sm"
                >{{ t('cv.name') }} *
                <input
                    v-model="cv.name"
                    required
                    maxlength="100"
                    :class="input"
                    data-test="cv-name"
                />
                <span v-if="err('name')" class="text-xs text-red-700">{{
                    err('name')
                }}</span>
            </label>
            <label class="block text-sm"
                >{{ t('cv.title') }}
                <input
                    v-model="cv.title"
                    maxlength="100"
                    :placeholder="t('cv.title_hint')"
                    :class="input"
                />
            </label>
            <div class="grid gap-2 sm:grid-cols-2">
                <label class="block text-sm"
                    >{{ t('cv.phone') }}
                    <input
                        v-model="cv.phone"
                        type="tel"
                        maxlength="30"
                        :class="input"
                    />
                </label>
                <label class="block text-sm"
                    >{{ t('cv.email') }}
                    <input
                        v-model="cv.email"
                        type="email"
                        maxlength="100"
                        :class="input"
                    />
                    <span v-if="err('email')" class="text-xs text-red-700">{{
                        err('email')
                    }}</span>
                </label>
            </div>
            <label class="block text-sm"
                >{{ t('cv.address') }}
                <input v-model="cv.address" maxlength="250" :class="input" />
            </label>
            <label class="block text-sm"
                >{{ t('cv.photo') }}
                <input
                    type="file"
                    accept="image/jpeg,image/png,image/webp"
                    class="mt-1 block w-full text-sm"
                    @change="onPhoto"
                />
                <span class="text-xs text-slate-500">{{
                    t('cv.photo_hint')
                }}</span>
            </label>
            <label class="block text-sm"
                >{{ t('cv.objective') }}
                <textarea
                    v-model="cv.objective"
                    rows="3"
                    maxlength="1000"
                    :class="input"
                />
            </label>
        </section>

        <!-- Education -->
        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('cv.education') }}</h2>
            <div
                v-for="(e, i) in cv.education"
                :key="'e' + i"
                class="grid grid-cols-2 gap-2 rounded-lg border bg-white p-2 dark:bg-slate-900"
            >
                <input
                    v-model="e.exam"
                    :placeholder="t('cv.exam')"
                    maxlength="100"
                    class="col-span-2 rounded border p-2"
                    data-test="cv-exam"
                />
                <input
                    v-model="e.institute"
                    :placeholder="t('cv.institute')"
                    maxlength="150"
                    class="col-span-2 rounded border p-2"
                />
                <input
                    v-model="e.board"
                    :placeholder="t('cv.board')"
                    maxlength="60"
                    class="rounded border p-2"
                />
                <input
                    v-model="e.year"
                    :placeholder="t('cv.year')"
                    maxlength="10"
                    class="rounded border p-2"
                />
                <input
                    v-model="e.result"
                    :placeholder="t('cv.result')"
                    maxlength="30"
                    class="rounded border p-2"
                />
                <button
                    type="button"
                    class="text-sm text-red-700"
                    @click="cv.education.splice(i, 1)"
                >
                    {{ t('cv.remove') }}
                </button>
            </div>
            <button
                v-if="cv.education.length < 8"
                type="button"
                class="text-sm text-teal-700 underline"
                @click="addEducation"
            >
                + {{ t('cv.add_education') }}
            </button>
        </section>

        <!-- Experience -->
        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('cv.experience') }}</h2>
            <div
                v-for="(x, i) in cv.experience"
                :key="'x' + i"
                class="grid grid-cols-2 gap-2 rounded-lg border bg-white p-2 dark:bg-slate-900"
            >
                <input
                    v-model="x.title"
                    :placeholder="t('cv.job_title')"
                    maxlength="100"
                    class="col-span-2 rounded border p-2"
                />
                <input
                    v-model="x.org"
                    :placeholder="t('cv.org')"
                    maxlength="150"
                    class="col-span-2 rounded border p-2"
                />
                <input
                    v-model="x.from"
                    :placeholder="t('cv.from')"
                    maxlength="20"
                    class="rounded border p-2"
                />
                <input
                    v-model="x.to"
                    :placeholder="t('cv.to')"
                    maxlength="20"
                    class="rounded border p-2"
                />
                <textarea
                    v-model="x.details"
                    :placeholder="t('cv.details')"
                    rows="2"
                    maxlength="600"
                    class="col-span-2 rounded border p-2"
                />
                <button
                    type="button"
                    class="col-span-2 text-left text-sm text-red-700"
                    @click="cv.experience.splice(i, 1)"
                >
                    {{ t('cv.remove') }}
                </button>
            </div>
            <button
                v-if="cv.experience.length < 8"
                type="button"
                class="text-sm text-teal-700 underline"
                @click="addJob"
            >
                + {{ t('cv.add_job') }}
            </button>
        </section>

        <!-- Skills, languages -->
        <section class="space-y-2">
            <label class="block text-sm"
                >{{ t('cv.skills') }}
                <textarea
                    v-model="cv.skills"
                    rows="2"
                    maxlength="800"
                    :placeholder="t('cv.skills_hint')"
                    :class="input"
                />
            </label>
            <label class="block text-sm"
                >{{ t('cv.languages') }}
                <input v-model="cv.languages" maxlength="200" :class="input" />
            </label>
        </section>

        <!-- Personal (common on Bangladeshi job CVs; all optional) -->
        <details class="rounded-lg border bg-white p-2 dark:bg-slate-900">
            <summary class="cursor-pointer font-semibold">
                {{ t('cv.personal') }}
            </summary>
            <div class="mt-2 grid gap-2 sm:grid-cols-2">
                <label v-for="k in personal" :key="k" class="block text-sm"
                    >{{ t('cv.' + k) }}
                    <input v-model="cv[k]" maxlength="100" :class="input" />
                </label>
                <label class="block text-sm sm:col-span-2"
                    >{{ t('cv.permanent_address') }}
                    <input
                        v-model="cv.permanent_address"
                        maxlength="250"
                        :class="input"
                    />
                </label>
            </div>
        </details>

        <!-- References -->
        <section class="space-y-2">
            <h2 class="font-semibold">{{ t('cv.references') }}</h2>
            <div
                v-for="(r, i) in cv.references"
                :key="'r' + i"
                class="space-y-2 rounded-lg border bg-white p-2 dark:bg-slate-900"
            >
                <input
                    v-model="r.name"
                    :placeholder="t('cv.ref_name')"
                    maxlength="100"
                    class="w-full rounded border p-2"
                />
                <textarea
                    v-model="r.details"
                    :placeholder="t('cv.ref_details')"
                    rows="2"
                    maxlength="250"
                    class="w-full rounded border p-2"
                />
                <button
                    type="button"
                    class="text-sm text-red-700"
                    @click="cv.references.splice(i, 1)"
                >
                    {{ t('cv.remove') }}
                </button>
            </div>
            <button
                v-if="cv.references.length < 3"
                type="button"
                class="text-sm text-teal-700 underline"
                @click="addReference"
            >
                + {{ t('cv.add_reference') }}
            </button>
        </section>

        <button
            type="button"
            class="w-full rounded-xl border border-teal-700 py-3 font-semibold text-teal-700 disabled:opacity-50"
            :disabled="previewing || !cv.name.trim()"
            data-test="cv-preview"
            @click="preview"
        >
            {{ previewing ? t('cv.previewing') : t('cv.preview') }}
        </button>
        <p v-if="previewError" class="text-sm text-red-700">
            {{ previewError }}
        </p>
    </div>
</template>
