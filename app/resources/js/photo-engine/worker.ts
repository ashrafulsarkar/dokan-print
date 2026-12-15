/// <reference lib="webworker" />
/**
 * Photo Engine worker: keeps the page responsive while MediaPipe runs (§3).
 * Messages: init → process → rerender (size change without re-detecting).
 */
import { loadMatting } from './matting';
import type { Matting, MattingPaths } from './matting';
import { loadModels } from './models';
import type { ModelPaths, Models } from './models';
import { autoParams, outputs, processPhoto } from './pipeline';
import type { Prepared, ProcessOptions } from './pipeline';
import type { PhotoParams, PresetRules } from './types';

let models: Promise<Models> | null = null;
let matting: Matting | null = null;
const prepared = new Map<string, Prepared>();

type Request =
    | { id: number; type: 'init'; paths: ModelPaths }
    | { id: number; type: 'precise'; paths: MattingPaths }
    | {
          id: number;
          type: 'process';
          key: string;
          file: Blob;
          preset: PresetRules;
          options: ProcessOptions;
          /** The page waits long enough for the precise model. */
          precise: boolean;
      }
    | {
          id: number;
          type: 'rerender';
          key: string;
          preset: PresetRules;
          options: ProcessOptions;
          params?: Partial<PhotoParams>;
      }
    | { id: number; type: 'forget'; key: string };

self.onmessage = async (event: MessageEvent<Request>) => {
    const msg = event.data;

    try {
        switch (msg.type) {
            case 'init':
                models ??= loadModels({ ...msg.paths, useModule: true });
                await models;
                reply(msg.id, { ready: true });
                break;

            case 'precise':
                matting ??= await loadMatting(msg.paths, (progress) =>
                    (self as unknown as Worker).postMessage({ progress }),
                );
                reply(msg.id, { ready: matting !== null });
                break;

            case 'process': {
                const m = await (models ??
                    Promise.reject(new Error('not initialised')));
                const { prepared: p, ...result } = await processPhoto(
                    msg.file,
                    msg.preset,
                    m,
                    msg.options,
                    msg.precise ? matting : null,
                );
                prepared.set(msg.key, p);
                reply(msg.id, result);
                break;
            }

            case 'rerender': {
                const p = prepared.get(msg.key);
                if (!p) {
                    throw new Error('unknown photo');
                }
                const auto = autoParams(p.analysis, msg.preset, msg.options);
                const params = {
                    ...auto.params,
                    ...msg.params,
                    preset_id: msg.preset.id,
                };
                if (!p.mask) {
                    params.background = null;
                }
                reply(msg.id, {
                    ...(await outputs(p, msg.preset, params)),
                    warnings: auto.warnings,
                    analysis: p.analysis,
                });
                break;
            }

            case 'forget':
                prepared.delete(msg.key);
                reply(msg.id, { ok: true });
                break;
        }
    } catch (e) {
        (self as unknown as Worker).postMessage({
            id: msg.id,
            error: e instanceof Error ? e.message : String(e),
        });
    }
};

function reply(id: number, result: unknown) {
    (self as unknown as Worker).postMessage({ id, result });
}
