import { Head, usePage } from "@inertiajs/react";
import { useState } from "react";
import clsx from "clsx";
import Notification from "@/Components/Notification";
import SiteHeader from "@/Components/Home/SiteHeader";
import { FooterSection } from "@/Components/Home/FramerHomeSections";
import "../../../css/home-redesign.css";
import "../../../css/community-redesign.css";

export default function PublicSiteShell({
	title,
	seo = null,
	homeShell = {},
	activeMatch = null,
	rootClassName = "",
	children,
}) {
	const { auth } = usePage().props;
	const user = auth?.user || null;
	const [newsletterEmail, setNewsletterEmail] = useState("");
	const [newsletterSent, setNewsletterSent] = useState(false);

	const header = homeShell?.header || {};
	const footer = homeShell?.footer || {};

	const handleNewsletterSubmit = (e) => {
		e.preventDefault();
		if (!newsletterEmail.trim()) return;
		setNewsletterSent(true);
		setNewsletterEmail("");
	};

	const pageTitle = seo?.title || title || "Famedic";

	return (
		<div className={clsx("fm-home-root min-h-screen flex flex-col overflow-x-hidden", rootClassName)}>
			<Head title={pageTitle}>
				{seo?.description && <meta name="description" content={seo.description} />}
				{seo?.title && <meta property="og:title" content={seo.title} />}
				{seo?.description && <meta property="og:description" content={seo.description} />}
				{seo?.url && <meta property="og:url" content={seo.url} />}
				{seo?.image && <meta property="og:image" content={seo.image} />}
				{seo && <meta property="og:type" content={seo.type || "website"} />}
			</Head>
			<Notification />

			<SiteHeader
				header={header}
				user={user}
				variant="bar"
				activeMatch={activeMatch}
			/>

			<main className="flex-1">{children}</main>

			<FooterSection
				footer={footer}
				email={newsletterEmail}
				setEmail={setNewsletterEmail}
				onSubmit={handleNewsletterSubmit}
				sent={newsletterSent}
			/>
		</div>
	);
}
