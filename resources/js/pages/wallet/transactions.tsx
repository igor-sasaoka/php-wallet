import { Head, Link } from '@inertiajs/react';
import AppLayout from '@/layouts/app-layout';
import {
    Card,
    CardContent,
    CardDescription,
    CardHeader,
    CardTitle,
} from '@/components/ui/card';
import { Button } from '@/components/ui/button';
import {
    type Account,
    type BreadcrumbItem,
    type PaginatedData,
    type Transaction,
} from '@/types';
import { ArrowDownIcon, ArrowLeft, ArrowUpIcon } from 'lucide-react';
import { cn } from '@/lib/utils';

interface TransactionsProps {
    account: Account;
    transactions: PaginatedData<Transaction>;
}

export default function Transactions({
    account,
    transactions,
}: TransactionsProps) {
    const breadcrumbs: BreadcrumbItem[] = [
        {
            title: 'Carteira',
            href: '/wallet',
        },
        {
            title: 'Transações',
            href: '/wallet/transactions',
        },
    ];

    return (
        <AppLayout breadcrumbs={breadcrumbs}>
            <Head title="Histórico de Transações" />

            <div className="flex h-full flex-1 flex-col gap-4 p-4">
                <div className="flex items-center gap-2">
                    <Link href="/wallet">
                        <Button variant="ghost" size="icon">
                            <ArrowLeft />
                        </Button>
                    </Link>
                    <div className="flex-1">
                        <h1 className="text-2xl font-bold">
                            Histórico de Transações
                        </h1>
                        <p className="text-sm text-muted-foreground">
                            Veja toda a atividade da sua carteira
                        </p>
                    </div>
                    <div className="text-right">
                        <p className="text-sm text-muted-foreground">
                            Saldo Atual
                        </p>
                        <p className="text-xl font-bold">
                            {account.formatted_balance}
                        </p>
                    </div>
                </div>

                <Card className="flex-1">
                    <CardHeader>
                        <CardTitle>Todas as Transações</CardTitle>
                        <CardDescription>
                            {transactions.total > 0
                                ? `Mostrando ${transactions.from} a ${transactions.to} de ${transactions.total} transações`
                                : 'Nenhuma transação encontrada'}
                        </CardDescription>
                    </CardHeader>
                    <CardContent>
                        {transactions.data.length === 0 ? (
                            <div className="flex flex-col items-center justify-center py-12 text-center">
                                <p className="text-muted-foreground">
                                    Nenhuma transação ainda
                                </p>
                                <p className="text-sm text-muted-foreground">
                                    Comece fazendo um depósito
                                </p>
                                <Link href="/wallet/deposit" className="mt-4">
                                    <Button>Fazer um Depósito</Button>
                                </Link>
                            </div>
                        ) : (
                            <>
                                <div className="space-y-2">
                                    {transactions.data.map((transaction) => (
                                        <div
                                            key={transaction.id}
                                            className="flex items-center justify-between rounded-lg border p-4 transition-colors hover:bg-accent"
                                        >
                                            <div className="flex items-center gap-4">
                                                <div
                                                    className={cn(
                                                        'rounded-full p-2',
                                                        transaction.is_debit
                                                            ? 'bg-green-100 dark:bg-green-900'
                                                            : 'bg-red-100 dark:bg-red-900',
                                                    )}
                                                >
                                                    {transaction.is_debit ? (
                                                        <ArrowDownIcon className="size-4 text-green-600 dark:text-green-400" />
                                                    ) : (
                                                        <ArrowUpIcon className="size-4 text-red-600 dark:text-red-400" />
                                                    )}
                                                </div>
                                                <div className="flex-1">
                                                    <div className="flex items-center gap-2">
                                                        <p className="font-medium">
                                                            {transaction.type ===
                                                            'deposit'
                                                                ? 'Depósito'
                                                                : transaction.is_debit
                                                                  ? 'Transferência Recebida'
                                                                  : 'Transferência Enviada'}
                                                        </p>
                                                        {transaction.description && (
                                                            <span className="text-sm text-muted-foreground">
                                                                ·{' '}
                                                                {
                                                                    transaction.description
                                                                }
                                                            </span>
                                                        )}
                                                    </div>
                                                    <div className="flex items-center gap-2 text-sm text-muted-foreground">
                                                        <span>
                                                            {transaction.date}
                                                        </span>
                                                        {transaction.counterparty && (
                                                            <>
                                                                <span>·</span>
                                                                <span>
                                                                    {transaction
                                                                        .counterparty
                                                                        .name ||
                                                                        transaction
                                                                            .counterparty
                                                                            .account_number}
                                                                </span>
                                                            </>
                                                        )}
                                                    </div>
                                                </div>
                                            </div>
                                            <div
                                                className={cn(
                                                    'text-right',
                                                    transaction.is_debit
                                                        ? 'text-green-600 dark:text-green-400'
                                                        : 'text-red-600 dark:text-red-400',
                                                )}
                                            >
                                                <p className="text-lg font-semibold">
                                                    {transaction.is_debit
                                                        ? '+'
                                                        : '-'}
                                                    {
                                                        transaction.formatted_amount
                                                    }
                                                </p>
                                            </div>
                                        </div>
                                    ))}
                                </div>

                                {/* Pagination */}
                                {transactions.last_page > 1 && (
                                    <div className="mt-6 flex items-center justify-between border-t pt-4">
                                        <p className="text-sm text-muted-foreground">
                                            Página {transactions.current_page} de{' '}
                                            {transactions.last_page}
                                        </p>
                                        <div className="flex gap-2">
                                            {transactions.links.map(
                                                (link, index) => {
                                                    if (!link.url) {
                                                        return (
                                                            <span
                                                                key={index}
                                                                className="px-3 py-1 text-sm text-muted-foreground"
                                                                dangerouslySetInnerHTML={{
                                                                    __html: link.label,
                                                                }}
                                                            />
                                                        );
                                                    }

                                                    return (
                                                        <Link
                                                            key={index}
                                                            href={link.url}
                                                            preserveScroll
                                                        >
                                                            <Button
                                                                variant={
                                                                    link.active
                                                                        ? 'default'
                                                                        : 'outline'
                                                                }
                                                                size="sm"
                                                                className="min-w-[2rem]"
                                                            >
                                                                <span
                                                                    dangerouslySetInnerHTML={{
                                                                        __html: link.label,
                                                                    }}
                                                                />
                                                            </Button>
                                                        </Link>
                                                    );
                                                },
                                            )}
                                        </div>
                                    </div>
                                )}
                            </>
                        )}
                    </CardContent>
                </Card>
            </div>
        </AppLayout>
    );
}