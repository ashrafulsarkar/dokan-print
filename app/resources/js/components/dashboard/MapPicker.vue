<script setup lang="ts">
import 'leaflet/dist/leaflet.css';
import type { Map as LeafletMap, Marker } from 'leaflet';
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';

/**
 * Pin the shop on a map (§5.6): Leaflet + OpenStreetMap tiles, no API key. Tap the map or
 * drag the pin; the coordinates go back through v-model.
 */
const lat = defineModel<number | string>('lat', { required: true });
const lng = defineModel<number | string>('lng', { required: true });
const el = ref<HTMLDivElement>();
let map: LeafletMap | undefined;
let marker: Marker | undefined;

// Bangladesh, roughly in the middle.
const FALLBACK: [number, number] = [23.8, 90.4];

onMounted(async () => {
    const L = (await import('leaflet')).default;
    const has = lat.value !== '' && lng.value !== '';
    const start: [number, number] = has
        ? [Number(lat.value), Number(lng.value)]
        : FALLBACK;

    map = L.map(el.value!).setView(start, has ? 16 : 7);
    L.tileLayer('https://tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; OpenStreetMap',
    }).addTo(map);

    const icon = L.divIcon({
        className: '',
        html: '<div style="font-size:28px;line-height:28px;transform:translate(-14px,-28px)">📍</div>',
    });

    const place = (p: [number, number]) => {
        lat.value = Number(p[0].toFixed(7));
        lng.value = Number(p[1].toFixed(7));

        if (marker) {
            marker.setLatLng(p);
        } else {
            marker = L.marker(p, { draggable: true, icon }).addTo(map!);
            marker.on('dragend', () => {
                const ll = marker!.getLatLng();
                place([ll.lat, ll.lng]);
            });
        }
    };

    if (has) {
        place(start);
    }

    map.on('click', (e) => place([e.latlng.lat, e.latlng.lng]));
});

// Typed coordinates move the pin.
watch([lat, lng], ([a, b]) => {
    if (map && marker && a !== '' && b !== '') {
        marker.setLatLng([Number(a), Number(b)]);
    }
});

onBeforeUnmount(() => map?.remove());
</script>

<template>
    <div
        ref="el"
        class="z-0 h-64 w-full rounded-lg border"
        data-test="map-picker"
    />
</template>
