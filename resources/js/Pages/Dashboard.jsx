import { Head } from '@inertiajs/react';
import AppLayout from '../Layouts/AppLayout';

function StatCard({ label, value, sub }) {
    return (
        <div className="bg-white rounded-xl border border-gray-200 p-6">
            <p className="text-sm font-medium text-gray-500">{label}</p>
            <p className="mt-2 text-3xl font-bold text-gray-900">{value.toLocaleString()}</p>
            {sub && <p className="mt-1 text-xs text-gray-400">{sub}</p>}
        </div>
    );
}

const SOURCE_LABELS = {
    sparkasse: 'Sparkasse',
    infranken: 'Infranken',
    immobilien_agentur_franken: 'Immobilien Agentur Franken',
};

export default function Dashboard({ stats }) {
    return (
        <AppLayout>
            <Head title="Dashboard" />

            <div className="mb-8">
                <h2 className="text-xl font-semibold text-gray-900">Overview</h2>
                <p className="mt-1 text-sm text-gray-500">Current status of crawled listings</p>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-3 gap-4 mb-8">
                <StatCard label="Total Listings" value={stats.total} />
                <StatCard
                    label="Active Listings"
                    value={stats.active}
                    sub={`${stats.total > 0 ? Math.round((stats.active / stats.total) * 100) : 0}% of total`}
                />
                <StatCard
                    label="Incomplete"
                    value={stats.incomplete}
                    sub="Missing data or syndicated"
                />
            </div>

            {Object.keys(stats.by_source).length > 0 && (
                <div className="bg-white rounded-xl border border-gray-200 p-6">
                    <h3 className="text-sm font-semibold text-gray-700 mb-4">Listings by Source</h3>
                    <div className="space-y-3">
                        {Object.entries(stats.by_source).map(([source, count]) => (
                            <div key={source} className="flex items-center gap-3">
                                <div className="w-36 text-sm text-gray-600 truncate">
                                    {SOURCE_LABELS[source] ?? source}
                                </div>
                                <div className="flex-1 bg-gray-100 rounded-full h-2">
                                    <div
                                        className="bg-blue-500 h-2 rounded-full"
                                        style={{
                                            width: `${stats.total > 0 ? (count / stats.total) * 100 : 0}%`,
                                        }}
                                    />
                                </div>
                                <div className="w-12 text-right text-sm font-medium text-gray-700">
                                    {count}
                                </div>
                            </div>
                        ))}
                    </div>
                </div>
            )}
        </AppLayout>
    );
}