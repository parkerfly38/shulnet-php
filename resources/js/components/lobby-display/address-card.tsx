import { Button } from '@/components/ui/button';
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card';
import { useClipboard } from '@/hooks/use-clipboard';
import { useTranslation } from '@/hooks/use-translation';
import { router } from '@inertiajs/react';
import { ExternalLink } from 'lucide-react';

/** The screen's secret address, and a way to change it. */
export default function AddressCard({ address }: Readonly<{ address: string }>) {
    const { t } = useTranslation();
    const [copied, copy] = useClipboard();

    const reset = () => {
        if (confirm(t('Give the display a new address? Every screen showing the old one goes blank until you open the new one on it.'))) {
            router.post('/admin/lobby-display/address', {}, { preserveScroll: true });
        }
    };

    return (
        <Card>
            <CardHeader>
                <CardTitle>{t('Address for the TV')}</CardTitle>
                <CardDescription>
                    {t("Open this in the TV's web browser and leave it open. Anyone with the address can see the display, including the names on the yahrzeit panel, so don't post it.")}
                </CardDescription>
            </CardHeader>
            <CardContent className="space-y-3">
                <code dir="ltr" className="block rounded-md bg-muted p-3 text-sm break-all">
                    {address}
                </code>
                <div className="flex flex-wrap gap-2">
                    <Button variant="outline" onClick={() => copy(address)}>
                        {copied === address ? t('Copied') : t('Copy')}
                    </Button>
                    <Button variant="outline" asChild>
                        <a href={address} target="_blank" rel="noreferrer">
                            <ExternalLink className="h-4 w-4" aria-hidden />
                            {t('Preview')}
                        </a>
                    </Button>
                    <Button variant="outline" onClick={reset}>
                        {t('New address')}
                    </Button>
                </div>
            </CardContent>
        </Card>
    );
}
