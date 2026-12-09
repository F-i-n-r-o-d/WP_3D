import React, { useEffect, useRef } from 'react';
import L from 'leaflet';

interface NightSkyMapProps {
    isDark?: boolean;
    showPollution?: boolean;
}

export default function NightSkyMap({ isDark = true, showPollution = true }: NightSkyMapProps) {
    const mapContainerRef = useRef<HTMLDivElement>(null);
    const mapInstanceRef = useRef<L.Map | null>(null);
    const pollutionLayerRef = useRef<L.TileLayer | null>(null);

    const nasaPollutionTiles = 'https://map1.vis.earthdata.nasa.gov/wmts-webmerc/VIIRS_CityLights_2012/default//GoogleMapsCompatible_Level8/{z}/{y}/{x}.jpg';

    // 1. Inicializace mapy
    useEffect(() => {
        if (!mapContainerRef.current || mapInstanceRef.current) return;

        const map = L.map(mapContainerRef.current, {
            center: [49.8175, 15.4730], // Střed ČR
            zoom: 8,
            zoomControl: false,
        });

        L.control.zoom({ position: 'bottomright' }).addTo(map);

        // Základní OpenStreetMap
        L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
            attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
            maxZoom: 19,
            className: 'osm-tile',
        }).addTo(map);

        // Satelitní vrstva nočních světel NASA
        const pollutionLayer = L.tileLayer(nasaPollutionTiles, {
            attribution: 'Noční světla &copy; NASA Earth Data / GIBS',
            opacity: 0.65,
            maxNativeZoom: 8,
            maxZoom: 19,
            className: 'nasa-tile',
        });

        if (showPollution) {
            pollutionLayer.addTo(map);
        }

        pollutionLayerRef.current = pollutionLayer;
        mapInstanceRef.current = map;

        // Testovací špendlík: Jizerská oblast tmavé oblohy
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

    // Reakce na zapnutí/vypnutí vrstvy znečištění z horní lišty
    useEffect(() => {
        if (!mapInstanceRef.current || !pollutionLayerRef.current) return;

        if (showPollution) {
            pollutionLayerRef.current.addTo(mapInstanceRef.current);
        } else {
            mapInstanceRef.current.removeLayer(pollutionLayerRef.current);
        }
    }, [showPollution]);

    return (
        <div className="relative w-full h-full min-h-[500px]">
            <div ref={mapContainerRef} className="w-full h-full z-0" />
        </div>
    );

}