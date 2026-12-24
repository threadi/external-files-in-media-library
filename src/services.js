/**
 * Show the services in Media > "Add External Files" as DataView (WordPress 7.0 or newer).
 *
 * The configuration is created by app/Plugin/Admin/Services_DataView.php.
 */
import { createRoot, useMemo, useState } from '@wordpress/element';
import { Button, Modal, VisuallyHidden } from '@wordpress/components';
import { DataViews, filterSortAndPaginate } from '@wordpress/dataviews';
import { dispatch, select } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import './services.scss';

const { services, features, preferences, texts } = window.efmlServices;

/** The labels of the groups in the order, in which they are shown. */
const GROUPS = {
	service: texts.services,
	extension: texts.extensions,
};
const GROUP_ORDER = Object.values( GROUPS );

/** Show only the service and its action in the table on small screens. */
const isSmallScreen = window.matchMedia( '(max-width: 782px)' ).matches;
const isPhone = window.matchMedia( '(max-width: 480px)' ).matches;

/** The settings of the layouts: "previewSize" is the minimal width of a tile (DataViews offers 120, 170, 230 and more). Two tiles fit next to each other on phones only with 120. */
const LAYOUTS = {
	grid: {
		fields: [ 'features', 'action' ],
		layout: { previewSize: isPhone ? 120 : 170 },
	},
	table: {
		fields: isSmallScreen ? [ 'action' ] : [ 'features', 'action' ],
		layout: { styles: { action: { width: '1%', align: 'end' } } },
	},
};

/** The settings of the view when it is opened for the first time. */
const DEFAULT_SETTINGS = {
	type: 'grid',
	perPage: 100,
	sort: { field: 'label', direction: 'asc' },
	showMedia: true,
	showTitle: true,
	showDescription: true,
};

/** The settings are saved in the preferences, which WordPress saves for each user. */
const getPreferences = () => select( preferencesStore ).get( ...preferences );
const setPreferences = ( value ) =>
	dispatch( preferencesStore ).set( ...preferences, value );

/**
 * Return the given entries of an object, if they are set.
 *
 * @param {Object}   object The object.
 * @param {string[]} keys   The names of the entries.
 *
 * @return {Object} The entries.
 */
const pick = ( object, keys ) =>
	Object.fromEntries(
		keys
			.filter( ( key ) => object?.[ key ] !== undefined )
			.map( ( key ) => [ key, object[ key ] ] )
	);

/**
 * Return the layouts with the settings of the user. Small screens always use their own settings.
 *
 * @return {Object} The layouts.
 */
const getLayouts = () => {
	const saved = isSmallScreen ? {} : getPreferences()?.layouts || {};
	return Object.fromEntries(
		Object.entries( LAYOUTS ).map( ( [ type, { fields, layout } ] ) => [
			type,
			{
				fields: saved[ type ]?.fields || fields,
				layout: {
					...layout,
					...pick( saved[ type ], [ 'previewSize', 'density' ] ),
				},
			},
		] )
	);
};

/**
 * Return the view with the settings of the user.
 *
 * @return {Object} The view.
 */
const getInitialView = () => {
	const settings = {
		...DEFAULT_SETTINGS,
		...pick( getPreferences(), Object.keys( DEFAULT_SETTINGS ) ),
	};
	const type = LAYOUTS[ settings.type ]
		? settings.type
		: DEFAULT_SETTINGS.type;
	return {
		search: '',
		page: 1,
		filters: [],
		groupBy: { field: 'group', direction: 'asc', showLabel: false },
		mediaField: 'icon',
		titleField: 'label',
		descriptionField: 'description',
		...settings,
		...getLayouts()[ type ],
		type,
	};
};

/**
 * Return the settings to save from a view. The search and the filters are not saved, as services would seem to be missing on the next visit.
 *
 * @param {Object} view The view.
 *
 * @return {Object} The settings.
 */
const getSettings = ( view ) => {
	const settings = pick( view, Object.keys( DEFAULT_SETTINGS ) );
	const layouts = getPreferences()?.layouts || {};
	return {
		...settings,
		layouts: isSmallScreen
			? layouts
			: {
					...layouts,
					[ view.type ]: {
						fields: view.fields,
						...pick( view.layout, [ 'previewSize', 'density' ] ),
					},
				},
	};
};

/**
 * Dialog to confirm the installation or activation of an extension.
 *
 * @param {Object}   props         The properties.
 * @param {Object}   props.item    The service of the extension.
 * @param {Function} props.onClose Called to close the dialog.
 */
const ExtensionDialog = ( { item, onClose } ) => {
	const { title, text, button, url } = item.extension;
	return (
		<Modal title={ title } onRequestClose={ onClose } size="medium">
			{ /* The text is escaped with wp_kses_post(). */ }
			<div dangerouslySetInnerHTML={ { __html: text } } />
			<div className="efml-services-dialog-buttons">
				<Button variant="tertiary" onClick={ onClose }>
					{ texts.cancel }
				</Button>
				{ url ? (
					<Button variant="primary" href={ url }>
						{ button }
					</Button>
				) : (
					<p>{ texts.not_allowed }</p>
				) }
			</div>
		</Modal>
	);
};

/**
 * The features of a service: as icons on the tiles, as text in the table.
 *
 * @param {Object}  props         The properties.
 * @param {Object}  props.item    The service.
 * @param {boolean} props.asIcons True to show the icons.
 */
const Features = ( { item, asIcons } ) => {
	const list = features.filter( ( { value } ) =>
		item.features.includes( value )
	);
	const text = list.map( ( { label } ) => label ).join( ', ' );
	if ( ! asIcons ) {
		return text;
	}
	return (
		<span className="efml-services-features">
			{ list.map( ( { value, label, icon } ) => (
				<span
					key={ value }
					title={ label }
					aria-hidden="true"
					dangerouslySetInnerHTML={ { __html: icon } }
				/>
			) ) }
			<VisuallyHidden>{ text }</VisuallyHidden>
		</span>
	);
};

/**
 * The button of a service: install or activate its extension, connect it or open it.
 *
 * @param {Object}   props              The properties.
 * @param {Object}   props.item         The service.
 * @param {boolean}  props.isGrid       True in the grid, where the whole tile opens the service.
 * @param {Function} props.onOpenDialog Called with the service to open the dialog for its extension.
 */
const Action = ( { item, isGrid, onOpenDialog } ) => {
	// show the button to install or activate the extension.
	if ( item.extension ) {
		const label = item.extension.installed ? texts.activate : texts.install;
		return (
			<Button
				variant="secondary"
				size="compact"
				onClick={ () => onOpenDialog( item ) }
				aria-label={ `${ label }: ${ item.label }` }
			>
				{ label }
			</Button>
		);
	}

	// show the button to connect the service.
	if ( item.connect ) {
		return (
			<Button
				className="efml-services-connect"
				variant="primary"
				size="compact"
				icon="admin-links"
				href={ item.url }
				aria-label={ `${ item.connect }: ${ item.label }` }
			>
				{ item.connect }
			</Button>
		);
	}

	// bail if the service could not be opened or if this is done by the tile.
	if ( isGrid || ! item.url ) {
		return null;
	}

	// show the button to open the service.
	return (
		<Button
			variant="tertiary"
			size="compact"
			href={ item.url }
			aria-label={ `${ texts.open }: ${ item.label }` }
		>
			{ texts.open }
		</Button>
	);
};

const App = () => {
	const [ dialogItem, setDialogItem ] = useState( null );
	const [ view, setView ] = useState( getInitialView );

	// save the settings of the view for the user, if they have been changed.
	const onChangeView = ( newView ) => {
		if (
			JSON.stringify( getSettings( newView ) ) !==
			JSON.stringify( getSettings( view ) )
		) {
			setPreferences( getSettings( newView ) );
		}
		setView( newView );
	};

	// go back to the default settings, but keep the actual search and filters.
	const onReset = () => {
		setPreferences( undefined );
		setView( {
			...getInitialView(),
			search: view.search,
			filters: view.filters,
		} );
	};

	const fields = useMemo(
		() => [
			{
				id: 'icon',
				label: texts.logo,
				enableSorting: false,
				enableHiding: false,
				filterBy: false,
				render: ( { item } ) => (
					<span className="efml-services-media">
						<span
							className={ `efml-service-icon efml-${ item.icon }` }
							aria-hidden="true"
						/>
					</span>
				),
			},
			{
				id: 'label',
				type: 'text',
				label: texts.service,
				enableGlobalSearch: true,
				enableHiding: false,
				filterBy: false,
			},
			{
				id: 'description',
				type: 'text',
				label: texts.description,
				enableGlobalSearch: true,
				enableSorting: false,
				filterBy: false,
				render: ( { item } ) =>
					view.type === 'grid' && item.description ? (
						<span
							className="efml-services-description"
							title={ item.description }
						>
							{ item.description }
						</span>
					) : (
						item.description
					),
			},
			{
				id: 'features',
				type: 'array',
				label: texts.features,
				elements: features,
				enableSorting: false,
				filterBy: { operators: [ 'isAll' ], isPrimary: true },
				render: ( { item } ) => (
					<Features item={ item } asIcons={ view.type === 'grid' } />
				),
			},
			{
				id: 'group',
				label: texts.type,
				getValue: ( { item } ) =>
					GROUPS[ item.extension ? 'extension' : 'service' ],
				sort: ( a, b, direction ) =>
					( GROUP_ORDER.indexOf( a ) - GROUP_ORDER.indexOf( b ) ) *
					( direction === 'asc' ? 1 : -1 ),
				enableHiding: false,
				filterBy: false,
			},
			{
				id: 'action',
				label: texts.action,
				enableSorting: false,
				enableHiding: false,
				filterBy: false,
				render: ( { item } ) => (
					<Action
						item={ item }
						isGrid={ view.type === 'grid' }
						onOpenDialog={ setDialogItem }
					/>
				),
			},
		],
		[ view.type ]
	);

	const { data, paginationInfo } = useMemo(
		() => filterSortAndPaginate( services, view, fields ),
		[ view, fields ]
	);

	return (
		<>
			<div className="efml-services-list">
				<DataViews
					data={ data }
					fields={ fields }
					view={ view }
					onChangeView={ onChangeView }
					paginationInfo={ paginationInfo }
					getItemId={ ( item ) => item.id }
					defaultLayouts={ getLayouts() }
					onReset={ getPreferences() ? onReset : false }
					searchLabel={ texts.search }
					isItemClickable={ ( item ) => !! item.url }
					renderItemLink={ ( { item, ...props } ) => (
						<a href={ item.url } { ...props }>
							{ props.children }
						</a>
					) }
				/>
			</div>
			{ dialogItem && (
				<ExtensionDialog
					item={ dialogItem }
					onClose={ () => setDialogItem( null ) }
				/>
			) }
		</>
	);
};

const element = document.getElementById( 'efml-services' );
if ( element ) {
	createRoot( element ).render( <App /> );
}
