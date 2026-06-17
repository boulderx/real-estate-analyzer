import { usePage, router } from '@inertiajs/react';

export default function AppLayout({ children }) {
    const { auth } = usePage().props;

    function logout(e) {
        e.preventDefault();
        router.post('/logout');
    }

    return (
        <div className="min-h-screen bg-gray-50">
            <header className="bg-white border-b border-gray-200">
                <div className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between">
                    <span className="text-lg font-semibold text-gray-900">
                        Real Estate Analyzer
                    </span>
                    <div className="flex items-center gap-4">
                        <span className="text-sm text-gray-500">{auth.user.name}</span>
                        <form onSubmit={logout}>
                            <button
                                type="submit"
                                className="text-sm text-gray-500 hover:text-gray-900 transition-colors"
                            >
                                Logout
                            </button>
                        </form>
                    </div>
                </div>
            </header>

            <main className="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
                {children}
            </main>
        </div>
    );
}