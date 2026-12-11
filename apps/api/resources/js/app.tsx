import '../css/app.css';
import { createInertiaApp } from '@inertiajs/react';
import AppLayout from '@/layouts/AppLayout';
import AuthLayout from '@/layouts/AuthLayout';

// The back office (10 §14). Pages are in ./pages; the server names them (Inertia::render).
createInertiaApp({
    pages: './pages',
    // Signed-in pages get the menu; the sign-in pages (and errors shown to someone signed out) do not.
    layout: (name, page) => (name.startsWith('auth/') || page.props.staff === null ? AuthLayout : AppLayout),
    // Each page sets its whole title, in its language.
    title: (title) => title,
    // The staff CSRF cookie (Identity\Http\Middleware\PreventStaffRequestForgery), not the
    // members' XSRF-TOKEN that the public site can read.
    http: { xsrfCookieName: 'marketeka_staff_xsrf' },
    progress: { color: '#0f766e', delay: 250 },
});
