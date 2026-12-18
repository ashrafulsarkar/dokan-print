import { invoke } from '@tauri-apps/api/core';

export interface AgentState {
    online: boolean;
    printing: boolean;
    paused: boolean;
    shop_name: string | null;
    last_error: string | null;
    printers: string[];
    /** From the dashboard; null means the Windows default printer. */
    document_printer: string | null;
    /** Already falls back to the document printer. */
    photo_printer: string | null;
}

export interface JobLog {
    id: number;
    token_no: number;
    kind: 'document' | 'photo' | 'convert';
    ok: boolean;
    message: string | null;
    at: string;
}

export interface Status {
    version: string;
    paired: boolean;
    server_url: string;
    device_name: string;
    shop_name: string | null;
    state: AgentState;
    jobs: JobLog[];
    update: [string, string | null] | null;
    counter_dir: string;
    dry_run: boolean;
}

export interface CounterFile {
    path: string;
    name: string;
    kind: 'photo' | 'document';
    word: boolean;
    size: number;
}

export const api = {
    status: () => invoke<Status>('get_status'),
    pair: (serverUrl: string, code: string, name: string) => invoke<string>('pair', { serverUrl, code, name }),
    unpair: () => invoke<void>('unpair'),
    setPaused: (paused: boolean) => invoke<void>('set_paused', { paused }),
    testPage: (printer: string | null) => invoke<void>('print_test_page', { printer }),
    openPrinterPreferences: (printer: string | null) => invoke<void>('open_printer_preferences', { printer }),
    openPrinterSettings: () => invoke<void>('open_printer_settings'),
    openCounterFolder: () => invoke<void>('open_counter_folder'),
    counterFiles: () => invoke<CounterFile[]>('counter_files'),
    counterDefaults: () => invoke<Record<string, unknown>>('counter_defaults'),
    readCounterFile: (path: string) => invoke<ArrayBuffer>('read_counter_file', { path }),
    counterSubmit: (request: unknown) => invoke<{ token_no: number }>('counter_submit', { request }),
};

export async function toBase64(blob: Blob): Promise<string> {
    const bytes = new Uint8Array(await blob.arrayBuffer());
    let binary = '';
    for (let i = 0; i < bytes.length; i += 0x8000) {
        binary += String.fromCharCode(...bytes.subarray(i, i + 0x8000));
    }

    return btoa(binary);
}
