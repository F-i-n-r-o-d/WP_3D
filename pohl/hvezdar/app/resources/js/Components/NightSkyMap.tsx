import React, { useEffect, useRef } from 'react';
import L from 'leaflet';

interface NightSkyMapProps {
    isDark?: boolean;
}

export default function NightSkyMap({ isDark = true }: NightSkyMapProps) {
    const mapContainerRef = useRef<HTMLDivElement>(null);
    const mapInstanceRef = useRef<L.Map | null>(null);

    useEffect(() => {
        if (!mapContainerRef.current || mapInstanceRef.current) return;

        // Geografický střed ČR
        const map = L.map(mapContainerRef.current, {
            center: [49.8175, 15.4730],
            zoom: 7,
            zoomControl: false,
        });

        L.control.zoom({ position: 'bottomright' }).addTo(map);

        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19,
        }).addTo(map);

        mapInstanceRef.current = map;

        const marker = L.circleMarker([50.8333, 15.3167], {
            radius: 8,
            fillColor: '#10B981',
            color: '#ffffff',
            weight: 2,
            opacity: 1,
            fillOpacity: 0.9,
        }).addTo(map);

        marker.bindPopup(`
            <div style="color: #111827; font-family: sans-serif; padding: 4px;">
                <h3 style="font-weight: bold; margin: 0 0 4px 0;">Jizerská oblast tmavé oblohy</h3>
                <p style="margin: 0; font-size: 13px;">Bortle: <b>3 (Výborná tma)</b></p>
            </div>
        `);

        return () => {
            map.remove();
            mapInstanceRef.current = null;
        };
    }, []);

    return (
        <div className="relative w-full h-full min-h-[500px]">
            <div ref={mapContainerRef} className="w-full h-full z-0" />
        </div>
    );
}