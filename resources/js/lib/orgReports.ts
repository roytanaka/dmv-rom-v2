import { type BreadcrumbItem } from '@/types';
import { trans } from 'laravel-vue-i18n';

/** Officer Tools › Reports, the crumb that leads every org report's trail (#1150). */
export function reportsCrumb(): BreadcrumbItem {
    return { title: trans('nav.officer.reports'), href: route('officer.reports') };
}
