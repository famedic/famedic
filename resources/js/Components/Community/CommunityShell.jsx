import PublicSiteShell from "@/Components/Home/PublicSiteShell";

export default function CommunityShell({ seo = {}, homeShell = {}, children }) {
	const resolvedSeo = {
		title: seo.title || "Comunidad Famedic",
		description:
			seo.description ||
			"Eventos, pláticas médicas, videos y redes sociales de la Comunidad Famedic.",
		url: seo.url,
		image: seo.image,
	};

	return (
		<PublicSiteShell
			seo={resolvedSeo}
			homeShell={homeShell}
			activeMatch="/comunidad"
			rootClassName="fm-comm-root"
		>
			{children}
		</PublicSiteShell>
	);
}
