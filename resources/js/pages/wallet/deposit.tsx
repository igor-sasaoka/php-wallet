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

interface DepositProps {
    account: Account;
}

export default function Deposit({ account }: DepositProps) {
    const [amountInReais, setAmountInReais] = useState('');
    const [generalErrors, setGeneralErrors] = useState<string[]>([]);

    const { data, setData, post, processing, errors, reset } = useForm({
        amount: 0,
        description: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Carteira',
            href: '/wallet',
        },
        {
            title: 'Depositar',
            href: '/wallet/deposit',
        },
    ];

    const handleAmountChange = (value: string) => {
        setAmountInReais(value);
        // Convert BRL to centavos
        const numValue = parseFloat(value.replace(',', '.')) || 0;
        setData('amount', Math.round(numValue * 100));
    };

    const { post: idempotentPost } = useIdempotencyKey({
        action: 'deposit',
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
        idempotentPost('/wallet/deposit', data);
    };

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Depositar Dinheiro" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex items-center gap-2">
                    <Link href="/wallet">
                        <Button variant="ghost" size="icon">
                            <ArrowLeft />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold">Depositar Dinheiro</h1>
                        <p className="text-sm text-muted-foreground">
                            Adicione fundos à sua carteira
                        </p>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    {/* Account Info */}
                    <Card>
                        <CardHeader>
                            <CardDescription>Saldo Atual</CardDescription>
                            <CardTitle className="text-2xl">
                                {account.formatted_balance}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm text-muted-foreground">
                                Conta: {account.account_number}
                            </p>
                        </CardContent>
                    </Card>

                    {/* Deposit Form */}
                    <Card className="md:col-span-2">
                        <CardHeader>
                            <CardTitle>Detalhes do Depósito</CardTitle>
                            <CardDescription>
                                Informe o valor que deseja depositar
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
                                    <Label htmlFor="amount">
                                        Valor (R$)
                                    </Label>
                                    <Input
                                        id="amount"
                                        type="number"
                                        step="0.01"
                                        min="1.00"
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
                                        Depósito mínimo: R$ 1,00
                                    </p>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="description">
                                        Descrição (opcional)
                                    </Label>
                                    <Input
                                        id="description"
                                        type="text"
                                        placeholder="e.g., Monthly salary"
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
                                        disabled={processing || !data.amount}
                                        className="flex-1"
                                    >
                                        {processing
                                            ? 'Processing...'
                                            : 'Deposit Money'}
                                    </Button>
                                    <Link href="/wallet" className="flex-1">
                                        <Button
                                            type="button"
                                            variant="outline"
                                            className="w-full"
                                        >
                                            Cancel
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