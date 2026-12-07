import { CheckCircle2, Info, Sparkles } from 'lucide-react';
import { useState } from 'react';

import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogHeader,
    DialogTitle,
} from '@/components/ui/dialog';
import HargaKonsumen, { type HargaKonsumenProps } from './harga-konsumen';

export default function SilindaPublic(props: HargaKonsumenProps) {
    const [infoOpen, setInfoOpen] = useState(true);

    return (
        <>
            <HargaKonsumen
                {...props}
                baseRoute="/silinda"
                pageTitle="Harga Pangan Silinda Jabar - Pasar Indramayu | DKPP Indramayu"
                pageDescription="Pemantauan harga pangan harian Silinda Jawa Barat di Pasar Daerah Indramayu."
                chartEndpoint="/api/silinda-chart-data"
                historyEndpoint="/api/silinda-history-data"
                monthlyHistoryEndpoint="/api/silinda-monthly-history-data"
                historyExcelEndpoint="/api/silinda-history-excel"
                monthlyHistoryExcelEndpoint="/api/silinda-monthly-history-excel"
            />

            <Dialog open={infoOpen} onOpenChange={setInfoOpen}>
                <DialogContent className="overflow-hidden border-teal-200/80 p-0 sm:max-w-md dark:border-teal-900">
                    <div className="bg-gradient-to-br from-[#004f4f] via-[#006565] to-emerald-700 px-6 py-5 text-white">
                        <div className="mb-2 inline-flex items-center gap-1.5 rounded-full bg-white/15 px-2.5 py-1 text-[11px] font-bold tracking-wide text-emerald-100 backdrop-blur-xs">
                            <Sparkles className="size-3.5 text-amber-300" />
                            <span>Informasi Sumber Data</span>
                        </div>
                        <DialogHeader className="text-left">
                            <DialogTitle className="flex items-center gap-2 text-lg font-extrabold text-white">
                                <Info className="size-5 shrink-0 text-emerald-200" />
                                Data Harga dari Silinda Jawa Barat
                            </DialogTitle>
                            <DialogDescription className="text-xs leading-relaxed text-emerald-100/90">
                                Transparansi informasi harga pangan eceran Pasar Daerah Indramayu secara otomatis dan akurat.
                            </DialogDescription>
                        </DialogHeader>
                    </div>

                    <div className="space-y-3.5 px-6 py-5 text-sm text-neutral-700 dark:text-neutral-200">
                        <p className="leading-relaxed">
                            Selamat datang! Seluruh data harga komoditas pangan yang tampil pada halaman ini merupakan{' '}
                            <strong className="text-[#006565] dark:text-teal-300">
                                hasil penarikan data langsung dari Aplikasi Silinda (Sistem Informasi Layanan Data) Provinsi Jawa Barat
                            </strong>{' '}
                            untuk pemantauan di <strong>Pasar Daerah Indramayu</strong>.
                        </p>

                        <div className="space-y-2 rounded-xl border border-teal-100 bg-teal-50/60 p-3.5 text-xs dark:border-teal-900/60 dark:bg-teal-950/30">
                            <div className="flex items-start gap-2">
                                <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-[#006565] dark:text-teal-300" />
                                <span>
                                    <strong>Sinkronisasi Harian:</strong> Data diperbarui otomatis setiap hari dari sistem resmi Silinda Jabar.
                                </span>
                            </div>
                            <div className="flex items-start gap-2">
                                <CheckCircle2 className="mt-0.5 size-4 shrink-0 text-[#006565] dark:text-teal-300" />
                                <span>
                                    <strong>Acuan HET Terpadu:</strong> Perbandingan Harga Eceran Tertinggi (HET) tetap mengacu pada standar HET Harga Konsumen DKPP Indramayu.
                                </span>
                            </div>
                        </div>

                        <DialogFooter className="pt-1">
                            <Button
                                type="button"
                                onClick={() => setInfoOpen(false)}
                                className="w-full bg-[#006565] text-xs font-extrabold text-white hover:bg-[#005252]"
                            >
                                Mengerti &amp; Lihat Data Harga
                            </Button>
                        </DialogFooter>
                    </div>
                </DialogContent>
            </Dialog>
        </>
    );
}
