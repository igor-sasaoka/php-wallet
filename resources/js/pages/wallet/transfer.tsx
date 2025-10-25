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
import { FormEvent, useState } from 'react';

interface TransferProps {
    account: Account;
}

export default function Transfer({ account }: TransferProps) {
    const [amountInReais, setAmountInReais] = useState('');

    const { data, setData, post, processing, errors, reset } = useForm({
        recipient_account: '',
        amount: 0,
        description: '',
    });

    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Wallet',
            href: '/wallet',
        },
        {
            title: 'Transfer',
            href: '/wallet/transfer',
        },
    ];

    const handleAmountChange = (value: string) => {
        setAmountInReais(value);
        // Convert BRL to centavos
        const numValue = parseFloat(value.replace(',', '.')) || 0;
        setData('amount', Math.round(numValue * 100));
    };

    const handleSubmit = (e: FormEvent) => {
        e.preventDefault();
        post('/wallet/transfer', {
            onSuccess: () => {
                reset();
                setAmountInReais('');
            },
        });
    };

    const maxAmount = account.balance / 100;

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Transfer Money" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex items-center gap-2">
                    <Link href="/wallet">
                        <Button variant="ghost" size="icon">
                            <ArrowLeft />
                        </Button>
                    </Link>
                    <div>
                        <h1 className="text-2xl font-bold">Transfer Money</h1>
                        <p className="text-sm text-muted-foreground">
                            Send money to another account
                        </p>
                    </div>
                </div>

                <div className="grid gap-4 md:grid-cols-3">
                    {/* Account Info */}
                    <Card>
                        <CardHeader>
                            <CardDescription>Available Balance</CardDescription>
                            <CardTitle className="text-2xl">
                                {account.formatted_balance}
                            </CardTitle>
                        </CardHeader>
                        <CardContent>
                            <p className="text-sm text-muted-foreground">
                                Account: {account.account_number}
                            </p>
                            <p className="mt-2 text-xs text-muted-foreground">
                                Maximum transfer: R${' '}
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
                            <CardTitle>Transfer Details</CardTitle>
                            <CardDescription>
                                Enter recipient and transfer amount
                            </CardDescription>
                        </CardHeader>
                        <CardContent>
                            <form onSubmit={handleSubmit} className="space-y-4">
                                <div className="space-y-2">
                                    <Label htmlFor="recipient_account">
                                        Recipient Account Number
                                    </Label>
                                    <Input
                                        id="recipient_account"
                                        type="text"
                                        placeholder="e.g., USER_123456"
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
                                        Enter the account number of the
                                        recipient
                                    </p>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="amount">
                                        Amount (R$)
                                    </Label>
                                    <Input
                                        id="amount"
                                        type="number"
                                        step="0.01"
                                        min="1.00"
                                        max={maxAmount}
                                        placeholder="0.00"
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
                                        Minimum: R$ 1,00 | Maximum: R${' '}
                                        {maxAmount.toLocaleString('pt-BR', {
                                            minimumFractionDigits: 2,
                                            maximumFractionDigits: 2,
                                        })}
                                    </p>
                                </div>

                                <div className="space-y-2">
                                    <Label htmlFor="description">
                                        Description (optional)
                                    </Label>
                                    <Input
                                        id="description"
                                        type="text"
                                        placeholder="e.g., Payment for services"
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
                                            : 'Transfer Money'}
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