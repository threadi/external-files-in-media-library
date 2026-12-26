/**
 * Show the files, which are used in contents, as DataView (WordPress 7.0 or newer).
 *
 * The configuration is created by app/Plugin/Admin/Content_DataView.php.
 */
import {
	createRoot,
	useCallback,
	useEffect,
	useMemo,
	useRef,
	useState,
} from '@wordpress/element';
import {
	Button,
	ExternalLink,
	Notice,
	ProgressBar,
} from '@wordpress/components';
import { DataViews } from '@wordpress/dataviews';
import { dispatch, select } from '@wordpress/data';
import { store as preferencesStore } from '@wordpress/preferences';
import { addQueryArgs } from '@wordpress/url';
import apiFetch from '@wordpress/api-fetch';
import './content-files.scss';

const {
	preferences,
	scan: initialScan,
	hasResult,
	external,
	cases,
	statuses,
	builders,
	postTypes,
	actions: actionLabels,
	exportHint,
	texts,
} = window.efmlContentFiles;

/** The number of contents, which are shown for a file before the others are hidden. */
const MAX_CONTENTS = 3;

/** The settings of the view, which are saved for the user. */
const SETTINGS = [ 'perPage', 'fields', 'layout' ];

/** Show less on small screens. */
const isSmallScreen = window.matchMedia( '(max-width: 782px)' ).matches;
const FIELDS = isSmallScreen ? [ 'status' ] : [ 'case', 'status', 'used_in' ];

/** The view when it is opened: only files of other servers. */
const DEFAULT_VIEW = {
	type: 'table',
	page: 1,
	perPage: 20,
	search: '',
	sort: { field: 'url', direction: 'asc' },
	filters: [ { field: 'case', operator: 'isAny', value: external } ],
	titleField: 'url',
	mediaField: 'preview',
	fields: FIELDS,
	layout: {},
};

/** The names of the filters in the REST API. */
const FILTERS = {
	case: 'cases',
	status: 'statuses',
	builder: 'builders',
	post_type: 'post_types',
};

/** The icons of the actions, which are shown directly in the table. */
const PRIMARY_ACTIONS = [ 'import', 'deliver', 'export' ];

/**
 * Replace the numbered placeholders in a text of the configuration.
 *
 * @param {string}             text   The text, e.g. with "%1$d".
 * @param {...(string|number)} values The values.
 *
 * @return {string} The text with the values.
 */
const fill = ( text, ...values ) =>
	text.replace( /%(\d)\$[ds]/g, ( match, number ) => values[ number - 1 ] );

const getLabel = ( elements, name ) =>
	elements.find( ( { value } ) => value === name )?.label || name;

/**
 * Return the entries of an object with the given names, if they are set.
 *
 * @param {Object}   object The object.
 * @param {string[]} keys   The names.
 *
 * @return {Object} The entries.
 */
const pick = ( object, keys ) =>
	Object.fromEntries(
		keys
			.filter( ( key ) => object?.[ key ] !== undefined )
			.map( ( key ) => [ key, object[ key ] ] )
	);

const getInitialView = () => ( {
	...DEFAULT_VIEW,
	...( isSmallScreen
		? {}
		: pick( select( preferencesStore ).get( ...preferences ), SETTINGS ) ),
} );

/**
 * Return the path for the REST API with the files of the given view.
 *
 * @param {Object} view The view.
 *
 * @return {string} The path.
 */
const getPath = ( view ) => {
	const args = {
		page: view.page,
		per_page: view.perPage,
		search: view.search,
		orderby: view.sort?.field,
		order: view.sort?.direction,
	};
	( view.filters || [] ).forEach( ( { field, value } ) => {
		if ( FILTERS[ field ] && value?.length ) {
			args[ FILTERS[ field ] ] = [].concat( value );
		}
	} );
	return addQueryArgs( '/efml/v1/content-files/', args );
};

/**
 * The preview of a file. Files of other servers are only loaded after a click, as the server gets the IP address.
 *
 * @param {Object} props      The properties.
 * @param {Object} props.item The file.
 */
const Preview = ( { item } ) => {
	const [ isLoaded, setIsLoaded ] = useState( false );
	const src = item.preview || ( isLoaded ? item.url : '' );
	if ( src ) {
		return (
			<img
				className="efml-content-files-preview"
				src={ src }
				alt=""
				referrerPolicy="no-referrer"
			/>
		);
	}
	if ( ! item.is_image ) {
		return (
			<span
				className="efml-content-files-preview dashicons dashicons-media-default"
				aria-hidden="true"
			/>
		);
	}
	return (
		<Button
			className="efml-content-files-preview"
			icon="visibility"
			label={ `${ texts.load_title }: ${ item.host }` }
			onClick={ ( event ) => {
				event.stopPropagation();
				setIsLoaded( true );
			} }
		/>
	);
};

/**
 * The contents, which use a file.
 *
 * @param {Object} props      The properties.
 * @param {Object} props.item The file.
 */
const UsedIn = ( { item } ) => {
	const [ showAll, setShowAll ] = useState( false );
	const { contents, hidden } = item.used_in;
	const list = showAll ? contents : contents.slice( 0, MAX_CONTENTS );
	return (
		<div className="efml-content-files-used-in">
			{ list.map( ( { title, type, builder, url }, index ) => (
				<div key={ index }>
					{ url ? <a href={ url }>{ title }</a> : title }{ ' ' }
					<span className="description">
						{ [ type, builder ].filter( Boolean ).join( ', ' ) }
					</span>
				</div>
			) ) }
			{ list.length < contents.length && (
				<Button variant="link" onClick={ () => setShowAll( true ) }>
					{ `${ texts.more } (${ contents.length })` }
				</Button>
			) }
			{ hidden > 0 && (
				<span className="description">
					{ fill( texts.hidden, hidden ) }
				</span>
			) }
		</div>
	);
};

/**
 * The dialog before files are added to the media library.
 *
 * @param {Object}   props            The properties.
 * @param {Object[]} props.items      The files.
 * @param {Function} props.closeModal Called to close the dialog.
 * @param {Function} props.onConfirm  Called with the files.
 */
const ImportDialog = ( { items, closeModal, onConfirm } ) => (
	<>
		<p>{ texts.import_text }</p>
		<p>{ texts.import_legal }</p>
		<div className="efml-content-files-buttons">
			<Button variant="tertiary" onClick={ closeModal }>
				{ texts.cancel }
			</Button>
			<Button
				variant="primary"
				onClick={ () => {
					closeModal();
					onConfirm( items );
				} }
			>
				{ items.length > 1
					? `${ texts.import_button } (${ items.length })`
					: texts.import_button }
			</Button>
		</div>
	</>
);

/**
 * The state of the search.
 *
 * @param {Object}   props         The properties.
 * @param {Object}   props.scan    The state.
 * @param {Function} props.onStart Called to start the search.
 */
const Scan = ( { scan, onStart } ) => {
	if ( scan.running ) {
		return (
			<div className="efml-content-files-scan" role="status">
				<p>
					<strong>{ texts.running }</strong>{ ' ' }
					{ fill( texts.scanned, scan.done, scan.total ) }
				</p>
				<ProgressBar
					value={
						scan.total > 0 ? ( 100 * scan.done ) / scan.total : 0
					}
				/>
			</div>
		);
	}
	if ( ! scan.finished ) {
		return (
			<div className="efml-content-files-scan">
				<p>{ texts.intro_search }</p>
				<Button variant="primary" onClick={ onStart }>
					{ texts.start }
				</Button>
			</div>
		);
	}
	return (
		<p>
			{ fill( texts.last, scan.finished ) }{ ' ' }
			<Button variant="link" onClick={ onStart }>
				{ texts.again }
			</Button>
		</p>
	);
};

const App = () => {
	const [ view, setView ] = useState( getInitialView );
	const [ data, setData ] = useState( { items: [], total: 0 } );
	const [ scan, setScan ] = useState( initialScan );
	const [ isLoading, setIsLoading ] = useState( hasResult );
	const [ progress, setProgress ] = useState( null );
	const [ notice, setNotice ] = useState( null );
	const [ selection, setSelection ] = useState( [] );
	const lastRequest = useRef( 0 );
	const path = getPath( view );

	// load the files of the actual view.
	const load = useCallback( () => {
		const request = ++lastRequest.current;
		setIsLoading( true );
		return apiFetch( { path } )
			.then( ( result ) => {
				// ignore the answer to an older request.
				if ( request === lastRequest.current ) {
					setData( result );
				}
			} )
			.catch( ( error ) =>
				setNotice( {
					status: 'error',
					messages: [ error?.message || texts.error ],
				} )
			)
			.finally( () => {
				if ( request === lastRequest.current ) {
					setIsLoading( false );
				}
			} );
	}, [ path ] );

	// wait a moment, as the search changes the view with every char.
	useEffect( () => {
		const timeout = setTimeout( load, 200 );
		return () => clearTimeout( timeout );
	}, [ load ] );

	// start or continue the search.
	const runScan = useCallback( ( start ) => {
		return apiFetch( {
			path: '/efml/v1/content-scan/',
			method: 'POST',
			data: { start },
		} )
			.then( ( state ) => {
				setScan( state );
				if ( ! state.running ) {
					// use the new names of editors and post types in the filters.
					window.location.reload();
				}
			} )
			.catch( ( error ) => {
				setScan( ( state ) => ( { ...state, running: false } ) );
				setNotice( {
					status: 'error',
					messages: [ error?.message || texts.error ],
				} );
			} );
	}, [] );

	// continue a running search as long as this page is open. Otherwise it runs in the background.
	useEffect( () => {
		if ( ! scan.running ) {
			return;
		}
		const timeout = setTimeout( () => runScan( false ), 1000 );
		return () => clearTimeout( timeout );
	}, [ scan, runScan ] );

	// run an action for the given files, one by one.
	const runAction = useCallback(
		async ( action, items ) => {
			const errors = [];
			setNotice( null );
			for ( const [ index, item ] of items.entries() ) {
				setProgress( { done: index, total: items.length } );
				try {
					await apiFetch( {
						path: `/efml/v1/content-files/${ item.id }`,
						method: 'POST',
						data: { action },
					} );
				} catch ( error ) {
					errors.push(
						`${ item.name }: ${ error?.message || texts.error }`
					);
				}
			}
			setProgress( null );
			setSelection( [] );
			setNotice(
				errors.length
					? { status: 'error', messages: errors }
					: { status: 'success', messages: [ texts.success ] }
			);
			load();
		},
		[ load ]
	);

	const actions = useMemo(
		() =>
			actionLabels.map( ( { value, label } ) => ( {
				id: value,
				label,
				isPrimary: PRIMARY_ACTIONS.includes( value ),
				supportsBulk: true,
				disabled: progress !== null,
				isEligible: ( item ) => item.actions.includes( value ),
				...( value === 'import'
					? {
							modalHeader: label,
							RenderModal: ( props ) => (
								<ImportDialog
									{ ...props }
									onConfirm={ ( items ) =>
										runAction( value, items )
									}
								/>
							),
						}
					: { callback: ( items ) => runAction( value, items ) } ),
			} ) ),
		[ runAction, progress ]
	);

	const fields = useMemo( () => {
		const filterBy = { operators: [ 'isAny' ] };
		return [
			{
				id: 'preview',
				label: texts.preview,
				enableSorting: false,
				filterBy: false,
				render: ( { item } ) => <Preview item={ item } />,
			},
			{
				id: 'url',
				type: 'text',
				label: texts.file,
				enableGlobalSearch: true,
				enableHiding: false,
				filterBy: false,
				render: ( { item } ) => (
					<div className="efml-content-files-file">
						{ item.edit_url ? (
							<a href={ item.edit_url }>{ item.name }</a>
						) : (
							<strong>{ item.name || item.host }</strong>
						) }
						<ExternalLink href={ item.url } title={ item.url }>
							{ item.host }
						</ExternalLink>
					</div>
				),
			},
			{
				id: 'case',
				label: texts.case,
				elements: cases,
				filterBy: { ...filterBy, isPrimary: true },
				render: ( { item } ) => (
					<div className="efml-content-files-text">
						{ getLabel( cases, item.case ) }
					</div>
				),
			},
			{
				id: 'status',
				label: texts.status,
				elements: statuses,
				filterBy: { ...filterBy, isPrimary: true },
				render: ( { item } ) => (
					<div className="efml-content-files-text">
						{ getLabel( statuses, item.status ) }
						{ item.message && (
							<span className="description efml-content-files-message">
								{ item.message }
							</span>
						) }
					</div>
				),
			},
			{
				id: 'used_in',
				label: texts.used_in,
				enableSorting: false,
				filterBy: false,
				render: ( { item } ) => <UsedIn item={ item } />,
			},
			{
				id: 'builder',
				label: texts.builder,
				elements: builders,
				enableSorting: false,
				enableHiding: false,
				filterBy,
				getValue: () => '',
			},
			{
				id: 'post_type',
				label: texts.post_type,
				elements: postTypes,
				enableSorting: false,
				enableHiding: false,
				filterBy,
				getValue: () => '',
			},
		];
	}, [] );

	// save the settings of the view for the user, if they have been changed.
	const onChangeView = ( newView ) => {
		const settings = pick( newView, SETTINGS );
		if (
			! isSmallScreen &&
			JSON.stringify( settings ) !==
				JSON.stringify( pick( view, SETTINGS ) )
		) {
			dispatch( preferencesStore ).set( ...preferences, settings );
		}
		setView( newView );
	};

	return (
		<>
			<p className="efml-content-files-intro">{ texts.intro }</p>
			<Scan scan={ scan } onStart={ () => runScan( true ) } />
			{ notice && (
				<Notice
					status={ notice.status }
					onRemove={ () => setNotice( null ) }
				>
					{ notice.messages.map( ( message, index ) => (
						<p key={ index }>{ message }</p>
					) ) }
				</Notice>
			) }
			{ progress && (
				<div className="efml-content-files-scan" role="status">
					<p>
						{ fill(
							texts.progress,
							progress.done,
							progress.total
						) }
					</p>
					<ProgressBar
						value={ ( 100 * progress.done ) / progress.total }
					/>
				</div>
			) }
			{ hasResult && (
				<div className="efml-content-files-list">
					<DataViews
						data={ data.items }
						fields={ fields }
						view={ view }
						onChangeView={ onChangeView }
						actions={ actions }
						selection={ selection }
						onChangeSelection={ setSelection }
						isLoading={ isLoading }
						paginationInfo={ {
							totalItems: data.total,
							totalPages: Math.ceil( data.total / view.perPage ),
						} }
						getItemId={ ( item ) => String( item.id ) }
						defaultLayouts={ { table: {} } }
						searchLabel={ texts.search }
						empty={ <p>{ texts.empty }</p> }
					/>
				</div>
			) }
			{ hasResult && exportHint && (
				<p className="description">{ exportHint }</p>
			) }
		</>
	);
};

const element = document.getElementById( 'efml-content-files' );
if ( element ) {
	createRoot( element ).render( <App /> );
}
