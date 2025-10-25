import { router } from '@inertiajs/react'; // Add this import
import { Head, useForm } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { type Account, type BreadcrumbItem } from '@/types';
import { ArrowLeft } from 'lucide-react';
import { Link } from '@inertiajs/react';
import { FormEvent, useState, useEffect } from 'react';
import { useIdempotencyKey } from '@/hooks/use-idempotency-key';
import AlertError from '@/components/alert-error';

interface TransferProps {
    account: Account;
}

export default function Transfer({ account }: TransferProps) {
    const [amountInReais, setAmountInReais] = useState('');
    const [generalErrors, setGeneralErrors] = useState<string[]>([]);

    const { data, setData, post, processing, errors, reset, clearErrors } = useForm({
        recipient_account: '',
        amount: 0,
        description: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Carteira',
            href: '/wallet',
        },
        {
            title: 'Transferir',
            href: '/wallet/transfer',
        },
    ];

    const handleAmountChange = (value: string) => {
        setAmountInReais(value);
        // Convert BRL to centavos
        const numValue = parseFloat(value.replace(',', '.')) || 0;
        setData('amount', Math.round(numValue * 100));
    };

    const { post: idempotentPost } = useIdempotencyKey({
        action: 'transfer',
        onSuccess: () => {
            reset();
            setAmountInReais('');
            setGeneralErrors([]);
        },
        onError: (errors) => {
            // Clear key and redirect to main page on error
            setGeneralErrors([]);
            router.visit('/wallet');
        }
    });

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        // Clear previous general errors
        setGeneralErrors([]);
        idempotentPost('/wallet/transfer', data);
    };

    const maxAmount = account.balance / 100;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Transferir Dinheiro" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex items-center gap-2">
                    <Link href="/wallet">
                        <Button variant="ghost" size="icon">
                            <ArrowLeft />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold">Transferir Dinheiro</h1>
                        <p className="text-sm text-muted-foreground">
                            Envie dinheiro para outra conta
                        </p>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    {/* Account Info */}
                    <Card>
                        <CardHeader>
                            <CardDescription>Saldo Disponível</CardDescription>
                            <CardTitle className="text-2xl">
                                {account.formatted_balance}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm text-muted-foreground">
                                Conta: {account.account_number}
                            </p>
                            <p className="mt-2 text-xs text-muted-foreground">
                                Transferência máxima: R${' '}
                                {maxAmount.toLocaleString('pt-BR', {
                                    minimumFractionDigits: 2,
                                    maximumFractionDigits: 2,
                                })}
                            </p>
                        </CardContent>
                    </Card>

                    {/* Transfer Form */}
                    <Card className="md:col-span-2">
                        <CardHeader>
                            <CardTitle>Detalhes da Transferência</CardTitle>
                            <CardDescription>
                                Informe o destinatário e o valor da transferência
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            {/* Display general errors */}
                            {generalErrors.length > 0 && (
                                <div className="mb-4">
                                    <AlertError errors={generalErrors} />
                                </div>
                            )}
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div className="space-y-2">
                                    <Label htmlFor="recipient_account">
                                        Número da Conta do Destinatário
                                    </Label>
                                    <Input
                                        id="recipient_account"
                                        type="text"
                                        placeholder="ex., USUARIO_123456"
                                        value={data.recipient_account}
                                        onChange={(e) =>
                                            setData(
                                                'recipient_account',
                                                e.target.value,
                                            )
                                        }
                                        aria-invalid={
                                            !!errors.recipient_account
                                        }
                                        required
                                    />
                                    {errors.recipient_account && (
                                        <p className="text-sm text-destructive">
                                            {errors.recipient_account}
                                        </p>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        Informe o número da conta do destinatário
                                    </p>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="amount">
                                        Valor (R$)
                                    </Label>
                                    <Input
                                        id="amount"
                                        type="number"
                                        step="0.01"
                                        min="1.00"
                                        max={maxAmount}
                                        placeholder="0,00"
                                        value={amountInReais}
                                        onChange={(e) =>
                                            handleAmountChange(e.target.value)
                                        }
                                        aria-invalid={!!errors.amount}
                                        required
                                    />
                                    {errors.amount && (
                                        <p className="text-sm text-destructive">
                                            {errors.amount}
                                        </p>
                                    )}
                                    <p className="text-xs text-muted-foreground">
                                        Mínimo: R$ 1,00 | Máximo: R${' '}
                                        {maxAmount.toLocaleString('pt-BR', {
                                            minimumFractionDigits: 2,
                                            maximumFractionDigits: 2,
                                        })}
                                    </p>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="description">
                                        Descrição (opcional)
                                    </Label>
                                    <Input
                                        id="description"
                                        type="text"
                                        placeholder="ex., Pagamento por serviços"
                                        value={data.description}
                                        onChange={(e) =>
                                            setData(
                                                'description',
                                                e.target.value,
                                            )
                                        }
                                        maxLength={255}
                                    />
                                    {errors.description && (
                                        <p className="text-sm text-destructive">
                                            {errors.description}
                                        </p>
                                    )}
                                </div>

                                <div className="flex gap-2 pt-4">
                                    <Button
                                        type="submit"
                                        disabled={
                                            processing ||
                                            !data.amount ||
                                            !data.recipient_account
                                        }
                                        className="flex-1"
                                    >
                                        {processing
                                            ? 'Processing...'
                                            : 'Transferir Dinheiro'}
                                    </Button>
                                    <Link href="/wallet" className="flex-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="w-full"
                                        >
                                            Cancelar
                                        </Button>
                                    </Link>
                                </div>
                            </form>
                        </CardContent>
                    </Card>
                </div>
            </div>
        </AppLayout>
    );
}