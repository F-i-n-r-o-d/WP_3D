import React, { FormEventHandler, useEffect } from 'react';
import { useForm } from '@inertiajs/react';
import Modal from '@/Components/Modal';
import InputLabel from '@/Components/InputLabel';
import TextInput from '@/Components/TextInput';
import InputError from '@/Components/InputError';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';

interface AddSpotModalProps {
    show: boolean;
    latitude: number | null;
    longitude: number | null;
    onClose: () => void;
}

const BORTLE_OPTIONS = [
    { value: 1, label: '1 – Absolutní tma' },
    { value: 2, label: '2 – Skutečně temná obloha' },
    { value: 3, label: '3 – Venkovská obloha (parky tmavé oblohy)' },
    { value: 4, label: '4 – Přechodová venkovská / příměstská' },
    { value: 5, label: '5 – Příměstská obloha' },
    { value: 6, label: '6 – Jasná příměstská obloha' },
    { value: 7, label: '7 – Přechod mezi předměstím a městem' },
    { value: 8, label: '8 – Městská obloha' },
    { value: 9, label: '9 – Centrum velkoměsta' },
];

export default function AddSpotModal({ show, latitude, longitude, onClose }: AddSpotModalProps) {
    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        name: '',
        latitude: '',
        longitude: '',
        bortle_scale: '3',
        elevation: '',
        description: '',
    });

    useEffect(() => {
        if (latitude !== null && longitude !== null) {
            setData((prev) => ({
                ...prev,
                latitude: latitude.toFixed(6),
                longitude: longitude.toFixed(6),
            }));
        }
    }, [latitude, longitude]);

    const handleClose = () => {
        clearErrors();
        onClose();
    };

    const submit: FormEventHandler = (e) => {
        e.preventDefault();

        post(route('spots.store'), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    };

    return (
        <Modal show={show} onClose={handleClose} maxWidth="lg">
            <form onSubmit={submit} className="p-6 bg-white dark:bg-slate-900">
                <div className="flex items-center justify-between pb-3 mb-4 border-b border-slate-200 dark:border-slate-800">
                    <div>
                        <h2 className="text-lg font-semibold text-slate-900 dark:text-white">
                            Přidat nové pozorovací místo
                        </h2>
                        <p className="text-xs text-slate-500 dark:text-slate-400">
                            Vybraná poloha: {data.latitude}, {data.longitude}
                        </p>
                    </div>
                </div>

                {/* Chyba souřadnic (např. mimo hranice ČR) */}
                {(errors.latitude || errors.longitude) && (
                    <div className="p-3 mb-4 text-sm text-red-600 bg-red-50 border border-red-200 rounded-lg dark:bg-red-950/50 dark:border-red-800 dark:text-red-400">
                        {errors.latitude || errors.longitude}
                    </div>
                )}

                <div className="space-y-4">
                    {/* Název místa */}
                    <div>
                        <InputLabel htmlFor="name" value="Název místa *" />
                        <TextInput
                            id="name"
                            type="text"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                            className="mt-1 block w-full dark:bg-slate-950 dark:border-slate-700"
                            placeholder="např. Vyhlídka nad Vltavou"
                            isFocused
                            required
                        />
                        <InputError message={errors.name} className="mt-1" />
                    </div>

                    {/* Bortleova stupnice a Nadmořská výška */}
                    <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <InputLabel htmlFor="bortle_scale" value="Bortleova stupnice (tma) *" />
                            <select
                                id="bortle_scale"
                                value={data.bortle_scale}
                                onChange={(e) => setData('bortle_scale', e.target.value)}
                                className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200 text-sm"
                                required
                            >
                                {BORTLE_OPTIONS.map((opt) => (
                                    <option key={opt.value} value={opt.value}>
                                        {opt.label}
                                    </option>
                                ))}
                            </select>
                            <InputError message={errors.bortle_scale} className="mt-1" />
                        </div>

                        <div>
                            <InputLabel htmlFor="elevation" value="Nadmořská výška (m n. m.)" />
                            <TextInput
                                id="elevation"
                                type="number"
                                min={100}
                                max={1605}
                                value={data.elevation}
                                onChange={(e) => setData('elevation', e.target.value)}
                                className="mt-1 block w-full dark:bg-slate-950 dark:border-slate-700"
                                placeholder="např. 650"
                            />
                            <InputError message={errors.elevation} className="mt-1" />
                        </div>
                    </div>

                    {/* Popis a přístupnost */}
                    <div>
                        <InputLabel htmlFor="description" value="Popis a přístupnost" />
                        <textarea
                            id="description"
                            rows={3}
                            value={data.description}
                            onChange={(e) => setData('description', e.target.value)}
                            className="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-indigo-500 focus:ring-indigo-500 dark:border-slate-700 dark:bg-slate-950 dark:text-slate-200 text-sm"
                            placeholder="Jak se tam dá dostat autem/pěšky, výhled na horizont, parkování..."
                        />
                        <InputError message={errors.description} className="mt-1" />
                    </div>
                </div>

                <div className="mt-6 flex items-center justify-end gap-3">
                    <SecondaryButton onClick={handleClose}>
                        Zrušit
                    </SecondaryButton>

                    <PrimaryButton disabled={processing}>
                        {processing ? 'Ukládám...' : 'Uložit místo'}
                    </PrimaryButton>
                </div>
            </form>
        </Modal>
    );
}