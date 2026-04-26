import AssetIcon from '@/Components/AssetIcon';
import InputError from '@/Components/InputError';
import InputLabel from '@/Components/InputLabel';
import PrimaryButton from '@/Components/PrimaryButton';
import SecondaryButton from '@/Components/SecondaryButton';
import TextInput from '@/Components/TextInput';
import { Link } from '@inertiajs/react';

export default function AssetForm({
    data,
    setData,
    errors,
    processing,
    onSubmit,
    submitLabel,
}) {
    return (
        <form
            onSubmit={onSubmit}
            className="space-y-6 rounded-lg bg-white p-6 shadow sm:p-8"
        >
            <div className="flex items-center gap-4 rounded-md border border-gray-200 bg-gray-50 p-4">
                <AssetIcon symbol={data.symbol} iconUrl={data.icon_url} size="lg" />
                <div className="min-w-0">
                    <div className="text-sm font-semibold text-gray-900">
                        {data.symbol || 'SYMBOL'}
                    </div>
                    <div className="truncate text-xs text-gray-500">
                        {data.name || '銘柄名'}
                    </div>
                </div>
            </div>

            <div className="grid grid-cols-1 gap-6 sm:grid-cols-2">
                <div>
                    <InputLabel htmlFor="symbol" value="シンボル" />
                    <TextInput
                        id="symbol"
                        type="text"
                        value={data.symbol}
                        onChange={(e) =>
                            setData('symbol', e.target.value.toUpperCase())
                        }
                        className="mt-1 block w-full font-mono uppercase"
                        placeholder="7203"
                        maxLength={20}
                        required
                        autoFocus
                    />
                    <p className="mt-1 text-xs text-gray-500">
                        英大文字・数字・ドットのみ（先頭は英数字）。例: 7203, AAPL, BRK.B
                    </p>
                    <InputError className="mt-2" message={errors.symbol} />
                </div>

                <div>
                    <InputLabel htmlFor="name" value="銘柄名" />
                    <TextInput
                        id="name"
                        type="text"
                        value={data.name}
                        onChange={(e) => setData('name', e.target.value)}
                        className="mt-1 block w-full"
                        placeholder="トヨタ自動車"
                        maxLength={100}
                        required
                    />
                    <InputError className="mt-2" message={errors.name} />
                </div>
            </div>

            <div>
                <InputLabel htmlFor="quote_id" value="Stooq quote_id (任意)" />
                <TextInput
                    id="quote_id"
                    type="text"
                    value={data.quote_id ?? ''}
                    onChange={(e) =>
                        setData('quote_id', e.target.value.toLowerCase())
                    }
                    className="mt-1 block w-full font-mono lowercase"
                    placeholder="7203.jp"
                    maxLength={40}
                />
                <p className="mt-1 text-xs text-gray-500">
                    <a
                        href="https://stooq.com/"
                        target="_blank"
                        rel="noreferrer"
                        className="text-indigo-600 hover:text-indigo-800"
                    >
                        Stooq
                    </a>
                    の銘柄コード（東証は <span className="font-mono">銘柄4桁.jp</span>、米国株は{' '}
                    <span className="font-mono">ティッカー.us</span>）。スケジュールの{' '}
                    <code className="rounded bg-gray-100 px-1">prices:update</code> で参照します。
                </p>
                <InputError className="mt-2" message={errors.quote_id} />
            </div>

            <div>
                <InputLabel htmlFor="icon_url" value="アイコン URL (任意)" />
                <TextInput
                    id="icon_url"
                    type="url"
                    value={data.icon_url ?? ''}
                    onChange={(e) => setData('icon_url', e.target.value)}
                    className="mt-1 block w-full"
                    placeholder="https://..."
                    maxLength={500}
                />
                <p className="mt-1 text-xs text-gray-500">
                    任意。ロゴ画像の URL を手動で指定できます。
                </p>
                <InputError className="mt-2" message={errors.icon_url} />
            </div>

            <div className="flex items-center justify-end gap-3">
                <Link href={route('assets.index')}>
                    <SecondaryButton type="button">キャンセル</SecondaryButton>
                </Link>
                <PrimaryButton disabled={processing}>{submitLabel}</PrimaryButton>
            </div>
        </form>
    );
}
