/* eslint-disable lingui/no-unlocalized-strings */
import {SolutionSlug} from "../solutions/slugs.ts";

export type CaseStudyService =
    | "invitations"
    | "registrations"
    | "access-control"
    | "badges"
    | "wristbands"
    | "attendance-sheet"
    | "on-site-staff"
    | "equipment-rental"
    | "influencer-campaign"
    | "online-ticketing"
    | "physical-presales"
    | "on-site-sales";

export interface CaseStudyResult {
    value: string;
    label: string;
}

export interface CaseStudyQuote {
    text: string;
    author: string;
    role: string;
    approved: boolean;
}

export interface CaseStudyPhoto {
    src: string;
    alt: string;
}

export interface CaseStudy {
    slug: string;
    client: string;
    eventName: string;
    draft: boolean;
    sector?: string;
    date?: string;
    location?: string;
    attendees?: string;
    summary?: string;
    challenge?: string;
    solution?: string[];
    results?: CaseStudyResult[];
    headline?: string;
    dayOf?: string;
    eventStartDate?: string;
    eventEndDate?: string;
    eventLocality?: string;
    eventCountryCode?: string;
    publishedAt?: string;
    updatedAt?: string;
    ticketingEventId?: number;
    lockedFigures?: boolean;
    quote?: CaseStudyQuote;
    photos?: CaseStudyPhoto[];
    services: CaseStudyService[];
    solutions?: SolutionSlug[];
    coverImage?: string;
    coverAlt?: string;
}

export const serviceLabels: Record<CaseStudyService, string> = {
    "invitations": "Invitations",
    "registrations": "Inscriptions en ligne",
    "access-control": "Contrôle d'accès QR code",
    "badges": "Badges imprimés sur place",
    "wristbands": "Bracelets QR code personnalisés",
    "attendance-sheet": "Émargement numérique",
    "on-site-staff": "Agents d'accueil le jour J",
    "equipment-rental": "Location de matériel",
    "influencer-campaign": "Campagne influenceurs",
    "online-ticketing": "Billetterie en ligne",
    "physical-presales": "Préventes physiques",
    "on-site-sales": "Vente sur place le jour J",
};

export const caseStudies: CaseStudy[] = [
    {
        slug: "somaroho",
        client: "Somaroho Festival",
        eventName: "Édition 2026",
        sector: "Festival",
        draft: false,
        date: "Du 5 au 9 août 2026",
        location: "Nosy Be, Madagascar",
        attendees: "93 020 bracelets",
        summary: "93 020 bracelets QR code contrôlés en cinq jours par 13 agents : le Somaroho Festival, à Nosy Be, a confié le contrôle de ses accès à PICHA Ticket.",
        challenge: "Le Somaroho Festival devait accueillir plusieurs dizaines de milliers de participants sur cinq journées. L'enjeu : contrôler rapidement chaque bracelet à l'entrée, éviter les erreurs et les fraudes, et donner aux équipes terrain une vision claire des accès à tout moment.",
        solution: [
            "93 020 bracelets QR code générés pour le lot principal",
            "Bracelets sécurisés : identifiant unique et signature pour chaque bracelet",
            "Scanner dédié, utilisable depuis le navigateur d'un smartphone, sans installation",
            "13 agents mobilisés à l'accueil",
            "Contrôle et validation de chaque bracelet en temps réel",
            "Suivi des statuts de chaque bracelet : attribué, utilisé, révoqué",
        ],
        results: [
            {value: "93 020", label: "bracelets émis et contrôlés"},
            {value: "5", label: "jours de festival"},
            {value: "13", label: "agents à l'accueil"},
            {value: "0", label: "fraude constatée"},
        ],
        quote: {
            text: "Avec plus de 93 000 bracelets à contrôler sur cinq jours, il nous fallait un système fiable. Grâce à PICHA Ticket, nos agents ont validé chaque entrée en temps réel, et nous n'avons constaté aucune fraude de tout le festival.",
            author: "Djamilah",
            role: "organisatrice du Somaroho Festival",
            approved: false,
        },
        services: ["wristbands", "access-control", "on-site-staff"],
        solutions: ["controle-acces-qr-code"],
        headline: "Comment le Somaroho Festival a contrôlé 93 020 bracelets QR code avec PICHA Ticket",
        eventStartDate: "2026-08-05",
        eventEndDate: "2026-08-09",
        eventLocality: "Nosy Be",
        eventCountryCode: "MG",
        publishedAt: "2026-10-01",
    },
    {
        slug: "innocent-event",
        coverImage: "https://ticket.picha.fr/api/storage/event_cover/couverture-xKWKO-Gk5r8.webp",
        coverAlt: "Affiche du concert Triangle des Bermudes, Innocent Event",
        client: "Innocent Event",
        eventName: "Triangle des Bermudes",
        sector: "Concerts et soirées",
        draft: false,
        ticketingEventId: 4,
        date: "Soirée du dimanche 11 octobre 2026, de 18 h à 0 h 30",
        location: "Le 5/5, rond-point de la Barge, Mamoudzou (Mayotte)",
        attendees: "810 personnes scannées à l'entrée",
        headline: "Billetterie de concert à Mayotte : 1 505 billets vendus et 810 entrées scannées pour Triangle des Bermudes",
        summary: "Billetterie en ligne, préventes au 5/5 et vente sur place : 1 505 billets vendus et 810 entrées scannées pour le concert Triangle des Bermudes à Mamoudzou.",
        challenge: "Innocent Event organise des concerts et des soirées à Mayotte. Pour Triangle des Bermudes, le dimanche 11 octobre 2026 au 5/5 à Mamoudzou, l'organisateur devait vendre vite sur deux canaux à la fois, en ligne et en préventes physiques, sans jamais vendre deux fois la même place. Le jour J, il fallait aussi faire entrer le public rapidement et continuer à vendre des billets sur place.",
        solution: [
            "Campagne influenceurs pour lancer la billetterie et relayer chaque palier de vente",
            "Billetterie en ligne sur le site de l'organisateur, innocent976.yt, avec paiement par carte bancaire",
            "Préventes physiques au 5/5 : billets émis par lots, décomptés du même stock que la vente en ligne",
            "Une offre « Vente flash » à quantité limitée, fermée automatiquement une fois épuisée",
            "Billet QR code envoyé par e-mail à chaque acheteur",
            "Contrôle d'accès par scan du QR code à l'entrée le jour J",
            "Vente de billets sur place le soir du concert",
        ],
        results: [
            {value: "1 505", label: "billets vendus du 1er au 11 octobre, tous canaux confondus"},
            {value: "810", label: "personnes scannées à l'entrée par QR code"},
            {value: "599", label: "billets vendus en ligne, par carte bancaire"},
            {value: "405", label: "billets écoulés en préventes physiques et ventes manuelles"},
            {value: "501", label: "billets vendus sur place le soir du concert"},
            {value: "292", label: "places « Vente flash » : offre épuisée"},
        ],
        dayOf: "Les portes ouvrent à 18 h et les premiers QR codes sont scannés dès cette heure (13 scans). L'affluence monte à 19 h avec 178 scans, puis le pic d'entrée se situe entre 20 h et 22 h, avec 302 puis 298 scans par heure : 600 personnes contrôlées en deux heures. Le flux retombe ensuite (19 scans entre 22 h et 23 h). Au total, 810 personnes ont été scannées à l'entrée.",
        services: ["influencer-campaign", "online-ticketing", "physical-presales", "access-control", "on-site-sales"],
        solutions: ["controle-acces-qr-code"],
        eventStartDate: "2026-10-11T18:00:00+03:00",
        eventEndDate: "2026-10-12T00:30:00+03:00",
        eventLocality: "Mamoudzou",
        eventCountryCode: "YT",
        publishedAt: "2026-10-07",
        updatedAt: "2026-10-12",
    },
    {
        slug: "mayotte-la-1ere-journee-portes-ouvertes",
        coverImage: "https://ticket.picha.fr/api/storage/event_cover/france-tv-mayotte2-2-Gie1w.webp",
        coverAlt: "Visuel de la journée portes ouvertes des 40 ans de Mayotte la 1ère",
        client: "Mayotte la 1ère",
        eventName: "Journée portes ouvertes",
        sector: "Média",
        draft: false,
        ticketingEventId: 6,
        lockedFigures: true,
        date: "Dimanche 18 octobre 2026, de 10 h à 16 h",
        location: "Mayotte la 1ère, Mayotte",
        attendees: "Plus de 2 000 visiteurs",
        headline: "Journée portes ouvertes de Mayotte la 1ère : plus de 2 000 visiteurs accueillis pour les 40 ans de la chaîne",
        summary: "Pour ses 40 ans, Mayotte la 1ère a accueilli plus de 2 000 visiteurs le 18 octobre 2026 : inscriptions en ligne et sur place, billets QR code, contrôle d'accès.",
        challenge: "Mayotte la 1ère, la chaîne de France Télévisions à Mayotte, a fêté ses 40 ans en ouvrant ses portes au public le dimanche 18 octobre 2026, de 10 h à 16 h. Au programme : un voyage dans les années 80 et plusieurs villages thématiques (médias et coulisses, souvenirs, influenceurs, saveurs gourmandes), sous le thème « Le salouva vous va si bien ». L'entrée était libre : la chaîne voulait connaître à l'avance le nombre de visiteurs, enregistrer aussi ceux qui arrivaient sans inscription et garder un accueil fluide toute la journée.",
        solution: [
            "Page d'inscription gratuite en ligne, sans paiement, accessible depuis un smartphone",
            "Billet QR code envoyé par e-mail à chaque inscrit",
            "Contrôle d'accès par scan du QR code à l'entrée le jour J",
            "Inscription sur place, par l'équipe d'accueil, des visiteurs arrivés sans billet",
            "Suivi des inscriptions et des entrées en temps réel pour les équipes de la chaîne",
        ],
        results: [
            {value: "+ de 2 000", label: "visiteurs accueillis sur la journée"},
            {value: "636", label: "inscriptions gratuites en ligne"},
            {value: "6 h", label: "d'ouverture continue, de 10 h à 16 h"},
        ],
        dayOf: "Les portes ouvrent à 10 h et l'affluence est immédiate : l'heure d'ouverture est la plus chargée de la journée. Les visiteurs inscrits en ligne présentent leur QR code à l'entrée, les autres sont enregistrés sur place par l'équipe d'accueil. Le flux reste soutenu jusqu'à la fermeture à 16 h, pour plus de 2 000 visiteurs accueillis sur la journée.",
        services: ["registrations", "access-control"],
        solutions: ["controle-acces-qr-code", "emargement-numerique"],
        eventStartDate: "2026-10-18T10:00:00+03:00",
        eventEndDate: "2026-10-18T16:00:00+03:00",
        eventCountryCode: "YT",
        publishedAt: "2026-10-07",
        updatedAt: "2026-10-20",
    },
    {
        slug: "innocent-event-halloween",
        coverImage: "https://ticket.picha.fr/api/storage/event_cover/flyer-terrell-led-paysage-vzvyq.webp",
        coverAlt: "Affiche de la soirée Halloween d'Innocent Event",
        client: "Innocent Event",
        eventName: "Halloween",
        sector: "Concerts et soirées",
        draft: false,
        ticketingEventId: 7,
        date: "Soirée du samedi 31 octobre 2026, de 20 h à 2 h 30",
        location: "Mayotte",
        attendees: "554 entrées scannées",
        headline: "Soirée Halloween à Mayotte : 568 billets et 97 % des participants scannés à l'entrée",
        summary: "Halloween d'Innocent Event à Mayotte : 568 billets entre vente en ligne et préventes, 554 entrées scannées, une vente flash de 100 places épuisée.",
        challenge: "Après Triangle des Bermudes, Innocent Event a repris PICHA Ticket pour sa soirée Halloween du 31 octobre 2026. Les billets se vendaient en ligne et en préventes physiques sur un stock commun, avec une vente flash pour lancer la billetterie. Le jour J, tout le monde devait entrer en quelques heures.",
        solution: [
            "Vente flash de 100 places à prix réduit, fermée automatiquement une fois épuisée",
            "Billetterie en ligne avec paiement par carte bancaire",
            "Préventes physiques décomptées du même stock que la vente en ligne",
            "Billet QR code envoyé par e-mail à chaque acheteur",
            "Contrôle d'accès par scan du QR code le jour J",
        ],
        results: [
            {value: "568", label: "billets émis, tous canaux confondus"},
            {value: "554", label: "entrées scannées, soit 97 % des billets"},
            {value: "100", label: "places « Vente flash » : offre épuisée"},
            {value: "272", label: "entrées entre 23 h et minuit"},
        ],
        dayOf: "Les premiers billets sont scannés après 20 h. Le flux monte à 22 h (99 entrées), puis atteint son pic entre 23 h et minuit avec 272 entrées en une heure. Il reste soutenu jusqu'à 1 h. Au total, 554 des 568 billets ont été présentés à l'entrée.",
        services: ["online-ticketing", "physical-presales", "access-control"],
        solutions: ["controle-acces-qr-code"],
        eventStartDate: "2026-10-31T20:00:00+03:00",
        eventEndDate: "2026-11-01T02:30:00+03:00",
        eventCountryCode: "YT",
        publishedAt: "2026-11-29",
        updatedAt: "2027-01-02",
    },
    {
        slug: "mayotte-la-1ere-concert-des-generations",
        coverImage: "https://ticket.picha.fr/api/storage/event_cover/concert-des-generations-xCD4j.webp",
        coverAlt: "Affiche du Concert des Générations, Mayotte la 1ère",
        client: "Mayotte la 1ère",
        eventName: "Le Concert des Générations",
        sector: "Média",
        draft: false,
        ticketingEventId: 14,
        date: "Samedi 14 novembre 2026, de 18 h 30 à 22 h 30",
        location: "Mayotte la 1ère, Mayotte",
        attendees: "281 invitations",
        headline: "Concert sur invitation à Mayotte : 281 invitations nominatives gérées pour Mayotte la 1ère",
        summary: "Le Concert des Générations de Mayotte la 1ère : 281 invitations nominatives réparties en quatre listes, billets QR code et contrôle d'accès à l'entrée.",
        challenge: "Pour Le Concert des Générations, Mayotte la 1ère n'ouvrait l'entrée que sur invitation. Il fallait distribuer des places à des publics différents (grand public, collaborateurs, partenaires, direction), savoir qui venait au titre de quelle liste et contrôler chaque invitation à l'entrée.",
        solution: [
            "Quatre types d'invitations, avec un quota pour chacun",
            "Invitations pour deux personnes destinées au grand public",
            "Invitation QR code envoyée par e-mail à chaque invité",
            "Contrôle d'accès par scan du QR code le jour J",
            "Suivi des inscriptions par liste pour les équipes de la chaîne",
        ],
        results: [
            {value: "281", label: "invitations nominatives émises"},
            {value: "4", label: "listes d'invités suivies séparément"},
            {value: "110", label: "entrées scannées entre 19 h et 21 h"},
        ],
        dayOf: "Les invités arrivent dès l'ouverture des portes. L'essentiel des entrées se fait en deux heures, entre 19 h et 21 h, avec un pic entre 19 h et 20 h. Chaque invitation scannée est rattachée à sa liste, ce qui permet à la chaîne de savoir qui est venu au titre de quel partenariat.",
        services: ["invitations", "access-control"],
        solutions: ["controle-acces-qr-code"],
        eventStartDate: "2026-11-14T18:30:00+03:00",
        eventEndDate: "2026-11-14T22:30:00+03:00",
        eventCountryCode: "YT",
        publishedAt: "2026-11-29",
        updatedAt: "2027-01-02",
    },
    {
        slug: "marche-des-amis",
        coverImage: "https://ticket.picha.fr/api/storage/event_cover/arrm-couverture-Fwlbx.webp",
        coverAlt: "Affiche de la 10e Marche des Amis, Amis Raid Rando de Mayotte",
        client: "Amis Raid Rando de Mayotte",
        eventName: "Marche des Amis, 10e édition",
        sector: "Sport et associations",
        draft: false,
        ticketingEventId: 15,
        date: "Novembre 2026",
        location: "Place de l'ancien marché, Mamoudzou (Mayotte)",
        attendees: "174 marcheurs contrôlés",
        headline: "Inscriptions à une marche associative à Mayotte : 184 inscrits et 95 % de présents pour la 10e Marche des Amis",
        summary: "10e Marche des Amis à Mamoudzou : 184 inscriptions avec tee-shirt collector, dont 162 payées en ligne, et 174 marcheurs contrôlés au départ.",
        challenge: "Pour sa 10e édition, l'association Amis Raid Rando de Mayotte voulait prendre les inscriptions en ligne, avec le tee-shirt collector inclus, et savoir exactement qui était présent au départ de la marche.",
        solution: [
            "Inscription en ligne avec paiement par carte bancaire, tee-shirt collector inclus",
            "Inscriptions hors ligne ajoutées au même registre",
            "Billet QR code envoyé par e-mail à chaque inscrit",
            "Contrôle des participants par scan du QR code",
        ],
        results: [
            {value: "184", label: "inscriptions"},
            {value: "162", label: "inscriptions payées en ligne"},
            {value: "174", label: "marcheurs contrôlés, soit 95 % des inscrits"},
        ],
        dayOf: "Les contrôles commencent tôt le matin, au retrait des tee-shirts et au départ de la marche. Près de la moitié des participants sont contrôlés dans les deux premières heures. Neuf inscrits sur dix ont été vus au départ, et presque toutes les inscriptions ont été faites en ligne, avant le jour J.",
        services: ["registrations", "online-ticketing", "access-control"],
        solutions: ["controle-acces-qr-code", "emargement-numerique"],
        eventLocality: "Mamoudzou",
        eventCountryCode: "YT",
        publishedAt: "2026-11-29",
        updatedAt: "2026-11-29",
    },
    {
        slug: "cci-mayotte-foire-de-l-industrie",
        coverImage: "https://ticket.picha.fr/api/storage/event_cover/affiche-foire-industrie-2026-b1COE.webp",
        coverAlt: "Affiche de la Foire de l'Industrie de Mayotte 2026, CCI Mayotte",
        client: "CCI Mayotte",
        eventName: "Foire de l'Industrie de Mayotte 2026",
        sector: "Institution",
        draft: false,
        ticketingEventId: 28,
        date: "Samedi 21 novembre 2026",
        location: "Place de la République, Mamoudzou (Mayotte)",
        attendees: "578 visiteurs enregistrés",
        headline: "Foire de l'Industrie de Mayotte : 578 visiteurs enregistrés sur place pour la CCI Mayotte",
        summary: "Foire de l'Industrie de Mayotte 2026 : 578 visiteurs enregistrés à l'entrée par la CCI Mayotte, place de la République à Mamoudzou, jusqu'à 117 par heure.",
        challenge: "La CCI Mayotte organisait la Foire de l'Industrie de Mayotte le 21 novembre 2026, place de la République à Mamoudzou. L'entrée était gratuite. La chambre voulait compter et identifier chaque visiteur à son arrivée, sans file d'attente, pour disposer d'une liste fiable après l'événement.",
        solution: [
            "Inscription gratuite des visiteurs directement à l'entrée",
            "Chaque visiteur enregistré compte comme entré",
            "Liste des visiteurs et décompte en temps réel pour les équipes de la CCI",
            "Export de la liste après l'événement",
        ],
        results: [
            {value: "578", label: "visiteurs enregistrés à l'entrée"},
            {value: "117", label: "enregistrements par heure au plus fort"},
            {value: "100 %", label: "des visiteurs identifiés le jour même"},
        ],
        dayOf: "Les enregistrements commencent dès l'ouverture et montent vite : plus de 110 visiteurs par heure pendant deux heures consécutives au plus fort de la matinée. Le flux reste soutenu ensuite, autour de 80 à 100 visiteurs par heure, avant de ralentir en fin de foire. Au total, 578 visiteurs ont été enregistrés.",
        services: ["registrations", "attendance-sheet"],
        solutions: ["emargement-numerique", "logiciel-evenement-collectivites"],
        eventStartDate: "2026-11-21",
        eventLocality: "Mamoudzou",
        eventCountryCode: "YT",
        publishedAt: "2026-11-29",
        updatedAt: "2026-11-29",
    },
];

export const isCaseStudyVisible = (caseStudy: CaseStudy): boolean => !caseStudy.draft || import.meta.env.DEV;

export const getVisibleCaseStudies = (): CaseStudy[] => caseStudies.filter(isCaseStudyVisible);

export const getCaseStudiesForSolution = (slug: SolutionSlug): CaseStudy[] =>
    getVisibleCaseStudies().filter((caseStudy) => caseStudy.solutions?.includes(slug));

export const getCaseStudyTitle = (caseStudy: CaseStudy): string =>
    caseStudy.client === caseStudy.eventName ? caseStudy.client : `${caseStudy.client} : ${caseStudy.eventName}`;
