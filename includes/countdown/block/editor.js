/* Countdown Timer block — editor UI. Plain ES5 so it needs no build step. */
(function (blocks, element, blockEditor, components, i18n, ServerSideRender) {
	'use strict';

	var el = element.createElement;
	var Fragment = element.Fragment;
	var __ = i18n.__;
	var InspectorControls = blockEditor.InspectorControls;
	var BlockControls = blockEditor.BlockControls;
	var AlignmentToolbar = blockEditor.AlignmentToolbar;
	var useBlockProps = blockEditor.useBlockProps;
	var useState = element.useState;
	var PanelColorSettings = blockEditor.PanelColorSettings;
	var PanelBody = components.PanelBody;
	var SelectControl = components.SelectControl;
	var TextControl = components.TextControl;
	var ToggleControl = components.ToggleControl;
	var DateTimePicker = components.DateTimePicker;
	var Placeholder = components.Placeholder;
	var Button = components.Button;
	var Dropdown = components.Dropdown;
	var config = window.haCountdownBlock || { styles: {}, timezone: '' };

	var styleOptions = Object.keys(config.styles).map(function (key) {
		return { value: key, label: config.styles[key] };
	});

	// Stored as "YYYY-MM-DD HH:MM" in site time; the picker wants "YYYY-MM-DDTHH:MM".
	// Anything else (older content, hand-edited markup, a value only PHP understands)
	// counts as "no date" for the picker, because the picker throws on values it cannot
	// parse and that takes the whole block down.
	var END_FORMAT = /^(\d{4})-(\d{2})-(\d{2})(?:[ T](\d{2}):(\d{2})(?::\d{2})?)?$/;
	function normalize(value) {
		var m = END_FORMAT.exec(value || '');
		if (!m) {
			return '';
		}
		var d = new Date(+m[1], +m[2] - 1, +m[3], +(m[4] || 0), +(m[5] || 0));
		if (isNaN(d.getTime()) || d.getMonth() !== +m[2] - 1 || d.getDate() !== +m[3]) {
			return '';
		}
		return m[1] + '-' + m[2] + '-' + m[3] + 'T' + (m[4] || '00') + ':' + (m[5] || '00');
	}
	function toPicker(value) {
		return normalize(value) || undefined;
	}
	function fromPicker(value) {
		return value ? value.slice(0, 16).replace('T', ' ') : '';
	}
	function readable(value) {
		if (!value) {
			return __('Choose end date & time', 'halloween-animations');
		}
		var local = normalize(value);
		// "YYYY-MM-DDTHH:MM" is parsed as local time, which is what we want to show.
		return local ? new Date(local).toLocaleString(undefined, { dateStyle: 'medium', timeStyle: 'short' }) : value;
	}

	function EndDatePicker(props) {
		return el(Dropdown, {
			popoverProps: { placement: 'bottom-start' },
			onToggle: props.onToggle,
			renderToggle: function (toggle) {
				return el(Button, {
					variant: props.value ? 'secondary' : 'primary',
					onClick: toggle.onToggle,
					'aria-expanded': toggle.isOpen
				}, readable(props.value));
			},
			renderContent: function () {
				return el('div', { style: { padding: '8px' } },
					el(DateTimePicker, {
						currentDate: toPicker(props.value),
						onChange: function (v) { props.onChange(fromPicker(v)); },
						is12Hour: false
					})
				);
			}
		});
	}

	blocks.registerBlockType('halloween-animations/countdown', {
		edit: function (props) {
			var a = props.attributes;
			var set = props.setAttributes;
			var blockProps = useBlockProps();
			// True while the date popover in the placeholder is open. The placeholder has to
			// stay mounted then, otherwise the first click on a day swaps in the preview,
			// closes the popover and the time can never be set.
			var pickerState = useState(false);
			var tzName = config.timezone === '+00:00' ? 'UTC' : config.timezone;
			var tzNote = tzName
				? __('Counts down in your site timezone:', 'halloween-animations') + ' ' + tzName
				: '';

			var inspector = el(InspectorControls, {},
				el(PanelBody, { title: __('Timer', 'halloween-animations'), initialOpen: true },
					el('p', { className: 'components-base-control__label' }, __('Ends at', 'halloween-animations')),
					el(EndDatePicker, { value: a.end, onChange: function (v) { set({ end: v }); } }),
					tzNote && el('p', { className: 'components-base-control__help', style: { marginTop: '8px' } }, tzNote),
					el(TextControl, {
						label: __('Heading (optional)', 'halloween-animations'),
						value: a.title,
						placeholder: __('e.g. Black Friday sale ends in', 'halloween-animations'),
						onChange: function (v) { set({ title: v }); }
					}),
					el(TextControl, {
						label: __('Message when finished', 'halloween-animations'),
						value: a.expiredText,
						help: __('Leave empty to hide the timer once it ends.', 'halloween-animations'),
						onChange: function (v) { set({ expiredText: v }); }
					}),
					el(ToggleControl, {
						label: __('Show seconds', 'halloween-animations'),
						checked: a.showSeconds,
						onChange: function (v) { set({ showSeconds: v }); }
					})
				),
				el(PanelBody, { title: __('Appearance', 'halloween-animations'), initialOpen: true },
					el(SelectControl, {
						label: __('Style', 'halloween-animations'),
						value: a.style,
						options: styleOptions,
						onChange: function (v) { set({ style: v }); }
					}),
					el(SelectControl, {
						label: __('Size', 'halloween-animations'),
						value: a.size,
						options: [
							{ value: 'small', label: __('Small', 'halloween-animations') },
							{ value: 'medium', label: __('Medium', 'halloween-animations') },
							{ value: 'large', label: __('Large', 'halloween-animations') }
						],
						onChange: function (v) { set({ size: v }); }
					}),
					el(SelectControl, {
						label: __('Labels', 'halloween-animations'),
						value: a.labels,
						options: [
							{ value: 'long', label: __('Days, Hours, Minutes', 'halloween-animations') },
							{ value: 'short', label: __('d, h, m', 'halloween-animations') }
						],
						onChange: function (v) { set({ labels: v }); }
					})
				),
				a.style !== 'simple' && el(PanelColorSettings, {
					title: __('Colors', 'halloween-animations'),
					initialOpen: false,
					colorSettings: [
						{ label: __('Box background', 'halloween-animations'), value: a.bgColor, onChange: function (v) { set({ bgColor: v || '#1e1e1e' }); } },
						{ label: __('Numbers & labels', 'halloween-animations'), value: a.textColor, onChange: function (v) { set({ textColor: v || '#ffffff' }); } }
					]
				})
			);

			var toolbar = el(BlockControls, {},
				el(AlignmentToolbar, { value: a.align, onChange: function (v) { set({ align: v || 'center' }); } })
			);

			var body = a.end && !pickerState[0]
				? el(ServerSideRender, { block: 'halloween-animations/countdown', attributes: a })
				: el(Placeholder, {
					icon: 'clock',
					label: __('Countdown Timer', 'halloween-animations'),
					instructions: __('Pick when the countdown ends. You can change the style in the block settings.', 'halloween-animations')
				}, el(EndDatePicker, {
					value: a.end,
					onChange: function (v) { set({ end: v }); },
					onToggle: function (isOpen) { pickerState[1](isOpen); }
				}));

			return el(Fragment, {}, toolbar, inspector, el('div', blockProps, body));
		},
		save: function () {
			return null; // Rendered by PHP so the shortcode and block always match.
		}
	});
})(window.wp.blocks, window.wp.element, window.wp.blockEditor, window.wp.components, window.wp.i18n, window.wp.serverSideRender);
