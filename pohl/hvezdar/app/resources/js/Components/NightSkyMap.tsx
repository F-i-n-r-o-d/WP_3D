import React, { useEffect, useRef } from 'react';
import L from 'leaflet';
import { Spot } from '@/types';

interface NightSkyMapProps {
    isDark?: boolean;
    showPollution?: boolean;
    spots?: Spot[];
}

export default function NightSkyMap({
    isDark = true,
    showPollution = true,
    spots = [],
}: NightSkyMapProps) {
    const mapContainerRef = useRef<HTMLDivElement>(null);
    const mapInstanceRef = useRef<L.Map | null>(null);
    const pollutionLayerRef = useRef<L.TileLayer | null>(null);
    const markersGroupRef = useRef<L.LayerGroup | null>(null);

    const nasaPollutionTiles = 'https://map1.vis.earthdata.nasa.gov/wmts-webmerc/VIIRS_CityLights_2012/default//GoogleMapsCompatible_Level8/{z}/{y}/{x}.jpg';

    // Výběr barvy špendlíku podle Bortleovy stupnice
    const getBortleColor = (bortle: number) => {
        if (bortle <= 3) return '#10B981'; // Smaragdově zelená (skvělá tma)
        if (bortle <= 5) return '#F59E0B'; // Jantarově žlutá (mírný smog)
        return '#EF4444'; // Červená (silný smog)
    };

    // 1. Inicializace mapy a vrstev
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

        // Satelitní vrstva NASA s vyhlazením
        const pollutionLayer = L.tileLayer(nasaPollutionTiles, {
            attribution: 'Noční světla &copy; NASA Earth Data / GIBS',
            opacity: 0.7, // <-- SNÍŽENO Z 1.0 NA 0.7 (aby šly pod Prahou vidět ulice)
            maxNativeZoom: 8,
            maxZoom: 19,
            className: 'nasa-tile',
        });

        if (showPollution) {
            pollutionLayer.addTo(map);
        }

        pollutionLayerRef.current = pollutionLayer;

        // Skupina pro špendlíky z databáze
        const markersGroup = L.layerGroup().addTo(map);
        markersGroupRef.current = markersGroup;

        mapInstanceRef.current = map;

        return () => {
            map.remove();
            mapInstanceRef.current = null;
        };
    }, []);

    // 2. Vykreslení všech špendlíků z databáze
    useEffect(() => {
        if (!mapInstanceRef.current || !markersGroupRef.current) return;

        // Vyčistit předchozí špendlíky
        markersGroupRef.current.clearLayers();

        // Projít všechna místa z databáze a vykreslit je
        spots.forEach((spot) => {
            const lat = Number(spot.latitude);
            const lng = Number(spot.longitude);
            const color = getBortleColor(spot.bortle_scale);

            const marker = L.circleMarker([lat, lng], {
                radius: 8,
                fillColor: color,
                color: '#ffffff',
                weight: 2,
                opacity: 1,
                fillOpacity: 0.9,
            }).addTo(markersGroupRef.current!);

            marker.bindPopup(`
                <div style="color: #0f172a; font-family: sans-serif; padding: 4px; max-width: 240px;">
                    <h3 style="font-weight: 700; margin: 0 0 6px 0; font-size: 14px;">${spot.name}</h3>
                    <div style="display: flex; gap: 6px; margin-bottom: 6px;">
                        <span style="background: ${color}20; color: ${color}; font-weight: 600; font-size: 11px; padding: 2px 6px; border-radius: 6px; border: 1px solid ${color}40;">
                            Bortle: ${spot.bortle_scale}
                        </span>
                        ${spot.elevation ? `<span style="background: #f1f5f9; color: #475569; font-size: 11px; padding: 2px 6px; border-radius: 6px;">⛰️ ${spot.elevation} m</span>` : ''}
                    </div>
                    ${spot.description ? `<p style="margin: 0; font-size: 12px; color: #64748b; line-height: 1.4;">${spot.description}</p>` : ''}
                </div>
            `);
        });
    }, [spots]);

    // 3. Reakce na zapnutí/vypnutí NASA vrstvy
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