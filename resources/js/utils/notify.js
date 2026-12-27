import Swal from 'sweetalert2';

function isDarkThemeActive() {
    return typeof document !== 'undefined' && Boolean(document.documentElement && document.documentElement.classList.contains('dark'));
}

export function getSwalThemeConfig({ isDestructive = false, variant, denyVariant = 'destructive' } = {}) {
    const isDark = isDarkThemeActive();
    const resolvedDenyVariant = variant ?? denyVariant;
    const isNeutralDeny = resolvedDenyVariant === 'neutral';

    if (isDark) {
        return {
            modal: {
                background: '#0f172a',
                color: '#f1f5f9',
                buttonsStyling: false,
                customClass: {
                    popup: 'border border-slate-700 rounded-2xl shadow-2xl backdrop-blur-md',
                    title: 'text-slate-100 font-bold text-lg',
                    htmlContainer: 'text-slate-300 text-xs leading-relaxed',
                    actions: 'gap-2',
                    confirmButton: isDestructive
                        ? 'px-4 py-2 bg-rose-600 hover:bg-rose-500 text-white text-xs font-semibold rounded-lg shadow-md shadow-rose-600/20 transition-all cursor-pointer'
                        : 'px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white text-xs font-semibold rounded-lg shadow-md shadow-indigo-600/20 transition-all cursor-pointer',
                    cancelButton: 'px-4 py-2 bg-slate-800 hover:bg-slate-700 text-slate-200 text-xs font-medium rounded-lg border border-slate-700 transition-all cursor-pointer',
                    denyButton: isNeutralDeny
                        ? 'px-4 py-2 bg-slate-700 hover:bg-slate-600 text-slate-100 text-xs font-semibold rounded-lg border border-slate-600 transition-all cursor-pointer'
                        : 'px-4 py-2 bg-rose-600 hover:bg-rose-500 text-white text-xs font-semibold rounded-lg shadow-md shadow-rose-600/20 transition-all cursor-pointer',
                },
            },
            toast: {
                toast: true,
                position: 'top-end',
                showConfirmButton: false,
                timer: 3500,
                timerProgressBar: true,
                background: '#0f172a',
                color: '#f1f5f9',
                buttonsStyling: false,
                customClass: {
                    popup: 'border border-slate-700 rounded-xl shadow-lg',
                    title: 'text-xs font-medium text-slate-100',
                },
                didOpen: (toast) => {
                    toast.addEventListener('mouseenter', Swal.stopTimer);
                    toast.addEventListener('mouseleave', Swal.resumeTimer);
                },
            },
        };
    }

    return {
        modal: {
            background: '#ffffff',
            color: '#0f172a',
            buttonsStyling: false,
            customClass: {
                popup: 'border border-slate-200 rounded-2xl shadow-xl backdrop-blur-md',
                title: 'text-slate-900 font-bold text-lg',
                htmlContainer: 'text-slate-600 text-xs leading-relaxed',
                actions: 'gap-2',
                confirmButton: isDestructive
                    ? 'px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold rounded-lg shadow-md shadow-rose-600/20 transition-all cursor-pointer'
                    : 'px-4 py-2 bg-indigo-600 hover:bg-indigo-700 text-white text-xs font-semibold rounded-lg shadow-md shadow-indigo-600/20 transition-all cursor-pointer',
                cancelButton: 'px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-medium rounded-lg border border-slate-300 transition-all cursor-pointer',
                denyButton: isNeutralDeny
                    ? 'px-4 py-2 bg-slate-200 hover:bg-slate-300 text-slate-800 text-xs font-semibold rounded-lg border border-slate-300 transition-all cursor-pointer'
                    : 'px-4 py-2 bg-rose-600 hover:bg-rose-700 text-white text-xs font-semibold rounded-lg shadow-md shadow-rose-600/20 transition-all cursor-pointer',
            },
        },
        toast: {
            toast: true,
            position: 'top-end',
            showConfirmButton: false,
            timer: 3500,
            timerProgressBar: true,
            background: '#ffffff',
            color: '#0f172a',
            buttonsStyling: false,
            customClass: {
                popup: 'border border-slate-200 rounded-xl shadow-lg',
                title: 'text-xs font-medium text-slate-800',
            },
            didOpen: (toast) => {
                toast.addEventListener('mouseenter', Swal.stopTimer);
                toast.addEventListener('mouseleave', Swal.resumeTimer);
            },
        },
    };
}

function fireModal(options, configOpts = {}) {
    const { modal } = getSwalThemeConfig(configOpts);
    return Swal.mixin(modal).fire(options);
}

export const notify = {
    /**
     * Show a success modal alert
     */
    success(title, text = '') {
        return fireModal({
            icon: 'success',
            title,
            text,
            iconColor: '#10b981', // emerald-500
        });
    },

    /**
     * Show an error modal alert
     */
    error(title, text = '') {
        return fireModal({
            icon: 'error',
            title,
            text,
            iconColor: '#f43f5e', // rose-500
        });
    },

    /**
     * Show a warning modal alert
     */
    warning(title, text = '') {
        return fireModal({
            icon: 'warning',
            title,
            text,
            iconColor: '#f59e0b', // amber-500
        });
    },

    /**
     * Show an info modal alert
     */
    info(title, text = '') {
        return fireModal({
            icon: 'info',
            title,
            text,
            iconColor: '#6366f1', // indigo-500
        });
    },

    /**
     * Show a confirmation modal (returns Promise<boolean>)
     */
    async confirm(title, text = '', confirmButtonText = 'Yes, Proceed', cancelButtonText = 'Cancel', isDestructive = false) {
        const result = await fireModal(
            {
                title,
                text,
                icon: isDestructive ? 'warning' : 'question',
                iconColor: isDestructive ? '#f43f5e' : '#6366f1',
                showCancelButton: true,
                confirmButtonText,
                cancelButtonText,
                reverseButtons: true,
            },
            { isDestructive }
        );

        return result.isConfirmed;
    },

    /**
     * Show a quick toast notification
     */
    toast(title, icon = 'success') {
        const { toast } = getSwalThemeConfig();
        return Swal.mixin(toast).fire({
            icon,
            title,
        });
    },
};

export default notify;
