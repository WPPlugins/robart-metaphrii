(function() {

    if (typeof ramphDesign === 'undefined') return;
    var nonce    = ramphDesign.nonce;
    var ajaxUrl  = ramphDesign.ajaxUrl;
    var langs    = ramphDesign.langs;
    var saved    = ramphDesign.saved;
    var themeMenuSupport = ramphDesign.themeMenuSupport;
    var blobIcon = ramphDesign.blobIcon;
    var iconBase = ramphDesign.iconBase;

    var currentType     = saved.switcher_style || '';
    var isDirty         = false;   // unsaved changes flag
    var currentSubTab   = 'style';
    var currentLocation = saved.sw_location || 'header'; // header | footer
    var currentSide     = saved.sw_side     || 'right';  // left | right

    // Types that have a Position tab
    var TYPES_WITH_POSITION = ['floating', 'sidetab', 'inject'];
    // Types that support header/footer toggle
    var TYPES_WITH_LOCATION = ['dropdown', 'inline', 'flags', 'inject'];

    // ── Helpers ───────────────────────────────────────────────────────────

    function gv(name, def) {
        var el = document.querySelector('[name="'+name+'"]');
        if (!el) return def !== undefined ? def : '';
        if (el.type === 'checkbox') return el.checked;
        if (el.type === 'radio') {
            var checked = document.querySelector('[name="'+name+'"]:checked');
            return checked ? checked.value : (def !== undefined ? def : '');
        }
        return el.value;
    }

    function sepChar(key) {
        return { pipe:'|', slash:'/', dot:'•', dash:'—', space:' ' }[key] || '|';
    }

    function miniLabel(lang, showFlags, showNames, nameFmt) {
        var out = '';
        if (showFlags && lang.flag) out += lang.flag + ' ';
        if (showNames) {
            if      (nameFmt === 'native') out += lang.native;
            else if (nameFmt === 'code')   out += lang.code;
            else if (nameFmt === 'both')   out += lang.name + ' / ' + lang.native;
            else                            out += lang.name;
        }
        return out.trim() || lang.code;
    }

    // ── Collect form values ───────────────────────────────────────────────

    function collectSettings() {
        var d = { action: 'ramph_save_design', nonce: nonce };
        d.switcher_style      = currentType;
        d.sw_placement        = (['floating','sidetab','menu'].indexOf(currentType) >= 0) ? currentType : 'shortcode';
        d.sw_location         = currentLocation;
        d.sw_side             = currentSide;
        d.switcher_show_flags = gv('switcher_show_flags', true)  ? '1' : '0';
        d.switcher_show_names = gv('switcher_show_names', true)  ? '1' : '0';
        d.sw_name_format      = gv('sw_name_format',  'english');
        d.sw_flag_size        = gv('sw_flag_size',    'medium');
        d.sw_separator        = gv('sw_separator',    'pipe');
        d.sw_bg               = gv('sw_bg',           '#ffffff');
        d.sw_text             = gv('sw_text',         '#333333');
        d.sw_border           = gv('sw_border',       '#dddddd');
        d.sw_border_width     = gv('sw_border_width', '1');
        d.sw_active_bg        = gv('sw_active_bg',    '#5184b3');
        d.sw_active_text      = gv('sw_active_text',  '#ffffff');
        d.sw_radius           = gv('sw_radius',       '6');
        d.sw_position         = gv('sw_position',     'bottom-right');
        d.sw_popout           = gv('sw_popout',        'auto');
        d.sw_offset_x         = gv('sw_offset_x',     '20');
        d.sw_offset_y         = gv('sw_offset_y',     '0');
        d.sw_margin_top       = gv('sw_margin_top',   '0');
        d.sw_margin_bottom    = gv('sw_margin_bottom','0');
        d.sw_padding          = gv('sw_padding',      '4');
        d.sw_gap              = gv('sw_gap',          '6');
        d.sw_align            = gv('sw_align',        'right');
        d.sw_menu_gap         = gv('sw_menu_gap',     '4');
        d.sw_tab_width        = gv('sw_tab_width',    '32');
        d.sw_tab_icon_size    = gv('sw_tab_icon_size','14');
        d.sw_flags_mode       = gv('sw_flags_mode',   'row');
        return d;
    }

    // ── Build control HTML per type ───────────────────────────────────────

    function rangeRow(label, name, min, max, val, unit, extraClass) {
        unit = unit || 'px';
        var cls = 'ramph-range-input' + (extraClass ? ' ' + extraClass : '');
        return '<div class="ramph-dash-stat-row">' +
            '<div class="ramph-set-label">' + label + ' <span class="ramph-set-hint ramph-range-val" data-for="'+name+'">'+val+unit+'</span></div>' +
            '<div class="ramph-set-control"><input type="range" name="'+name+'" min="'+min+'" max="'+max+'" value="'+val+'" class="'+cls+'"></div>' +
            '</div>';
    }

    function selectRow(label, name, options, val) {
        var opts = options.map(function(o){
            return '<option value="'+o[0]+'"'+(o[0]===val?' selected':'')+'>'+o[1]+'</option>';
        }).join('');
        return '<div class="ramph-dash-stat-row">' +
            '<div class="ramph-set-label">'+label+'</div>' +
            '<div class="ramph-set-control"><select name="'+name+'" class="ramph-set-select">'+opts+'</select></div>' +
            '</div>';
    }

    function colourRow(label, name, val) {
        return '<div class="ramph-dash-stat-row">' +
            '<div class="ramph-set-label">'+label+'</div>' +
            '<div class="ramph-set-control"><input type="color" name="'+name+'" value="'+val+'" class="ramph-color-input"></div>' +
            '</div>';
    }

    function toggleRow(label, name, checked) {
        return '<div class="ramph-dash-stat-row">' +
            '<div class="ramph-set-label">'+label+'</div>' +
            '<div class="ramph-set-control"><label class="ramph-flip-switch">' +
            '<input type="checkbox" name="'+name+'" value="1"'+(checked?' checked':'')+'>'+
            '<span class="ramph-flip-track"><span class="ramph-flip-thumb"></span></span>' +
            '</label></div></div>';
    }

    function cardOpen(title) { return '<div class="ramph-dash-card"><div class="ramph-dash-card-header"><h3>'+title+'</h3></div><div class="ramph-dash-card-body">'; }
    function cardClose()     { return '</div></div>'; }

    function flagSizeOptions(val) {
        return selectRow('Flag Size','sw_flag_size',[['small','Small'],['medium','Medium'],['large','Large']],val);
    }
    function nameFormatOptions(val) {
        return selectRow('Name Format','sw_name_format',[['english','English (French)'],['native','Native (Français)'],['both','Both (French / Français)'],['code','Code (FR)']],val);
    }
    function flagsNamesBlock(s) {
        return toggleRow('Show Flags','switcher_show_flags', s.switcher_show_flags) +
               flagSizeOptions(s.sw_flag_size) +
               toggleRow('Show Names','switcher_show_names', s.switcher_show_names) +
               nameFormatOptions(s.sw_name_format);
    }
    function coloursBlock(s, opts) {
        // opts: array of which colour rows to include
        opts = opts || ['bg','text','border','border_width','active_bg','active_text','radius'];
        var html = '';
        if (opts.indexOf('bg')           >= 0) html += colourRow('Background',       'sw_bg',           s.sw_bg);
        if (opts.indexOf('text')         >= 0) html += colourRow('Text',              'sw_text',         s.sw_text);
        if (opts.indexOf('border')       >= 0) html += colourRow('Border Colour',     'sw_border',       s.sw_border);
        if (opts.indexOf('border_width') >= 0) html += rangeRow('Border Width',       'sw_border_width', 0, 5,  s.sw_border_width);
        if (opts.indexOf('active_bg')    >= 0) html += colourRow('Active Background', 'sw_active_bg',    s.sw_active_bg);
        if (opts.indexOf('active_text')  >= 0) html += colourRow('Active Text',       'sw_active_text',  s.sw_active_text);
        if (opts.indexOf('radius')       >= 0) html += rangeRow('Border Radius',      'sw_radius',       0, 40, s.sw_radius);
        return html;
    }
    function spacingBlock(s) {
        return rangeRow('Margin Top',        'sw_margin_top',    0, 60, s.sw_margin_top)    +
               rangeRow('Margin Bottom',     'sw_margin_bottom', 0, 60, s.sw_margin_bottom) +
               rangeRow('Padding',           'sw_padding',       0, 40, s.sw_padding)       +
               rangeRow('Gap between items', 'sw_gap',           0, 40, s.sw_gap)           +
               selectRow('Alignment','sw_align',[['left','Left'],['center','Centre'],['right','Right']],s.sw_align);
    }

    // Types that use the location+side placement system
    var TYPES_WITH_PLACEMENT = ['dropdown', 'inline', 'flags', 'inject'];

    function buildLocationSideCard() {
        // If footer is unavailable and currently selected, silently flip to header
        var footerUnavailable = !themeMenuSupport.themeHasFooter;
        if (footerUnavailable && currentLocation === 'footer') {
            currentLocation = 'header';
        }

        var locBtns = ['header','footer'].map(function(loc) {
            var active    = currentLocation === loc;
            var disabled  = loc === 'footer' && footerUnavailable;
            var bg        = disabled ? '#f0f0f0' : (active ? '#5184b3' : '#fff');
            var border    = disabled ? '#ddd'    : (active ? '#5184b3' : '#ddd');
            var color     = disabled ? '#bbb'    : (active ? '#fff'    : '#444');
            var weight    = active ? '600' : '400';
            var cursor    = disabled ? 'not-allowed' : 'pointer';
            var title     = disabled ? ' title="Your theme does not support a footer menu location"' : '';
            return '<button type="button" class="ramph-loc-btn'+(active?' ramph-loc-btn--active':'')+(disabled?' ramph-loc-btn--disabled':'')+'"'
                + (disabled ? ' disabled' : '')
                + ' data-loc="'+loc+'"'
                + title
                + ' style="flex:1;padding:8px 0;border:1px solid '+border+';border-radius:6px;background:'+bg+';color:'+color+';font-size:13px;font-weight:'+weight+';cursor:'+cursor+';transition:all .15s;">'
                + loc.charAt(0).toUpperCase()+loc.slice(1)
                + (disabled ? ' <span style="font-size:10px;opacity:.7;">(unavailable)</span>' : '')
                + '</button>';
        }).join('');

        var sideBtns = ['left','right'].map(function(side) {
            var active = currentSide === side;
            return '<button type="button" class="ramph-side-btn'+(active?' ramph-side-btn--active':'')+'" data-side="'+side+'" style="flex:1;padding:8px 0;border:1px solid '+(active?'#5184b3':'#ddd')+';border-radius:6px;background:'+(active?'#5184b3':'#fff')+';color:'+(active?'#fff':'#444')+';font-size:13px;font-weight:'+(active?'600':'400')+';cursor:pointer;transition:all .15s;">'+side.charAt(0).toUpperCase()+side.slice(1)+'</button>';
        }).join('');

        // Warning for valid but unconfigured selections
        var warning = '';
        if (currentLocation === 'header' && !themeMenuSupport.hasHeaderMenu) {
            warning = '⚠ No header menu assigned. <a href="'+themeMenuSupport.settingsUrl+'">Settings → Nav Menu Placement</a>';
        } else if (currentLocation === 'footer' && !themeMenuSupport.hasFooterMenu) {
            warning = '⚠ No footer menu assigned. <a href="'+themeMenuSupport.settingsUrl+'">Settings → Nav Menu Placement</a>';
        }

        return cardOpen('Placement') +
            '<div class="ramph-dash-stat-row ramph-dash-stat-row--block">' +
                '<div class="ramph-set-label" style="margin-bottom:6px;">Location</div>' +
                '<div style="display:flex;gap:8px;">'+locBtns+'</div>' +
            '</div>' +
            '<div class="ramph-dash-stat-row ramph-dash-stat-row--block">' +
                '<div class="ramph-set-label" style="margin-bottom:6px;">Side</div>' +
                '<div style="display:flex;gap:8px;">'+sideBtns+'</div>' +
            '</div>' +
            (warning ? '<div class="ramph-dash-stat-row ramph-dash-stat-row--block"><div class="ramph-design-placement-warn">'+warning+'</div></div>' : '') +
            cardClose();
    }

    function buildAlignmentPreview(type, s) {
        var wHTML = buildWidgetHTML(type, s);
        if (!wHTML) return '';
        var mt  = parseInt(s.sw_margin_top    || 0);
        var mb  = parseInt(s.sw_margin_bottom || 0);
        var pad = parseInt(s.sw_padding       || 4);
        var align = s.sw_align || 'right';
        var justifyMap = { left: 'flex-start', center: 'center', right: 'flex-end' };
        var justify = justifyMap[align] || 'flex-end';
        return cardOpen('Spacing &amp; Alignment Preview') +
            '<div id="ramph-align-preview" style="' +
                'background:#e8eaed;border-radius:6px;overflow:hidden;' +
                'min-height:80px;display:flex;flex-direction:column;' +
            '">' +
                '<div style="background:#c8cdd4;height:28px;display:flex;align-items:center;padding:0 12px;font-size:10px;color:#555;letter-spacing:.04em;">PAGE STRIP</div>' +
                '<div id="ramph-align-preview-inner" style="' +
                    'margin-top:'+mt+'px;' +
                    'margin-bottom:'+mb+'px;' +
                    'padding:'+pad+'px 12px;' +
                    'display:flex;' +
                    'justify-content:'+justify+';' +
                    'align-items:center;' +
                '">' +
                    wHTML +
                '</div>' +
            '</div>' +
            cardClose();
    }

    function buildAlignmentControls(type, s) {
        // Floating: the blob's corner is set in the Position tab, but the
        // direction its language menu pops out is an alignment choice.
        if (type === 'floating') {
            return cardOpen('Pop-out direction') +
                '<p class="ramph-set-hint" style="margin:0 0 10px;">Which way the language menu opens from the blob.</p>' +
                selectRow('Menu opens', 'sw_popout', [
                    ['auto','Auto (based on corner)'],
                    ['up','Upwards'],
                    ['down','Downwards']
                ], s.sw_popout || 'auto') +
                cardClose();
        }
        // Sidetab has no alignment concept — keep the pointer note.
        if (type === 'sidetab') {
            return '<p class="ramph-set-hint" style="padding:12px 0;">Alignment is set in the Position tab for this switcher type.</p>';
        }
        var placementCard = TYPES_WITH_PLACEMENT.indexOf(type) >= 0 ? buildLocationSideCard() : '';
        if (type === 'flags') {
            return placementCard +
                buildAlignmentPreview(type, s) +
                cardOpen('Spacing &amp; Alignment') +
                rangeRow('Margin Top',    'sw_margin_top',    0, 60, s.sw_margin_top)    +
                rangeRow('Margin Bottom', 'sw_margin_bottom', 0, 60, s.sw_margin_bottom) +
                selectRow('Alignment', 'sw_align', [['left','Left'],['center','Centre'],['right','Right']], s.sw_align) +
                cardClose();
        }
        if (type === 'inject') {
            return placementCard + buildAlignmentPreview(type, s);
        }
        return placementCard +
            buildAlignmentPreview(type, s) +
            cardOpen('Spacing &amp; Alignment') + spacingBlock(s) + cardClose();
    }

    // Position grid — locked unless PRO
    function positionGrid(val) {
        var positions = [
            ['top-left','Top Left'],['top-right','Top Right'],
            ['middle-left','Middle Left'],['middle-right','Middle Right'],
            ['bottom-left','Bottom Left'],['bottom-right','Bottom Right']
        ];
        var html = '<p class="ramph-set-hint" style="margin-bottom:12px;">Choose where the switcher sits on screen.</p>';
        positions.forEach(function(p) {
            html += '<label class="ramph-position-radio">' +
                '<input type="radio" name="sw_position" value="'+p[0]+'"'+(p[0]===val?' checked':'')+'>'+
                ' '+p[1]+
                '</label>';
        });
        html += rangeRow('Offset X','sw_offset_x', 0, 100, saved.sw_offset_x, 'px') +
                rangeRow('Offset Y','sw_offset_y', 0, 100, saved.sw_offset_y, 'px');
        return html;
    }

    // ── Per-type control definitions ──────────────────────────────────────

    function buildStyleControls(type, s) {
        var html = '';
        switch (type) {
            case 'dropdown':
                html += cardOpen('<img src="' + iconBase + 'display_option.svg" class="ramph-scope-block-icon" alt=""> Display') + flagsNamesBlock(s) + cardClose();
                html += cardOpen('<img src="' + iconBase + 'shapes.svg" class="ramph-scope-block-icon" alt=""> Colours &amp; Shape') + coloursBlock(s) + cardClose();
                html += cardOpen('<img src="' + iconBase + 'dropdown.svg" class="ramph-scope-block-icon" alt=""> Dropdown') + rangeRow('Gap to menu', 'sw_menu_gap', 0, 30, s.sw_menu_gap) + cardClose();
                break;
            case 'inline':
                html += cardOpen('<img src="' + iconBase + 'display_option.svg" class="ramph-scope-block-icon" alt=""> Display') + flagsNamesBlock(s) +
                        selectRow('Separator','sw_separator',[['pipe','| Pipe'],['slash','/ Slash'],['dot','• Dot'],['dash','— Dash'],['space','Space']],s.sw_separator) +
                        cardClose();
                html += cardOpen('<img src="' + iconBase + 'shapes.svg" class="ramph-scope-block-icon" alt=""> Colours') + coloursBlock(s, ['text','active_text']) + cardClose();
                break;
            case 'flags':
                var fIsExpand = (s.sw_flags_mode === 'expand');
                html += cardOpen('<img src="' + iconBase + 'display_option.svg" class="ramph-scope-block-icon" alt=""> Display') +
                    flagSizeOptions(s.sw_flag_size) +
                    selectRow('Behaviour', 'sw_flags_mode', [['row','Always visible'],['expand','Click to expand']], s.sw_flags_mode) +
                    '<div class="ramph-flags-row-gap' + (fIsExpand ? ' ramph-row-disabled' : '') + '">' +
                        rangeRow('Gap between flags', 'sw_gap', 0, 30, s.sw_gap, 'px') +
                    '</div>' +
                    '<div class="ramph-flags-menu-gap' + (!fIsExpand ? ' ramph-row-disabled' : '') + '">' +
                        rangeRow('Gap between items', 'sw_menu_gap', 0, 30, s.sw_menu_gap, 'px') +
                    '</div>' +
                    cardClose();
                break;
            case 'floating':
                html += cardOpen('<img src="' + iconBase + 'display_option.svg" class="ramph-scope-block-icon" alt=""> Display') + flagsNamesBlock(s) + cardClose();
                html += cardOpen('<img src="' + iconBase + 'shapes.svg" class="ramph-scope-block-icon" alt=""> Colours &amp; Shape') + coloursBlock(s, ['bg','text','active_bg','active_text','radius']) + cardClose();
                break;
            case 'sidetab':
                html += cardOpen('<img src="' + iconBase + 'display_option.svg" class="ramph-scope-block-icon" alt=""> Display') + flagsNamesBlock(s) + cardClose();
                html += cardOpen('<img src="' + iconBase + 'shapes.svg" class="ramph-scope-block-icon" alt=""> Colours &amp; Shape') + coloursBlock(s, ['bg','text','active_bg','active_text','radius']) + cardClose();
                html += cardOpen('Tab Size') +
                    rangeRow('Tab Width',    'sw_tab_width',     20, 60, s.sw_tab_width) +
                    rangeRow('Icon Size',    'sw_tab_icon_size', 10, 28, s.sw_tab_icon_size) +
                    cardClose();
                break;
            case 'menu':
                html += cardOpen('<img src="' + iconBase + 'display_option.svg" class="ramph-scope-block-icon" alt=""> Display') + flagsNamesBlock(s) + cardClose();
                html += cardOpen('<img src="' + iconBase + 'shapes.svg" class="ramph-scope-block-icon" alt=""> Colours &amp; Shape') + coloursBlock(s, ['bg','text','active_bg','active_text','radius']) + cardClose();
                break;
            case 'inject':
                html += cardOpen('<img src="' + iconBase + 'display_option.svg" class="ramph-scope-block-icon" alt=""> Display') + flagsNamesBlock(s) + cardClose();
                html += cardOpen('<img src="' + iconBase + 'shapes.svg" class="ramph-scope-block-icon" alt=""> Colours &amp; Shape') + coloursBlock(s, ['bg','text','border','border_width','active_bg','active_text','radius']) + cardClose();
                break;
        }
        return html;
    }

    function buildPositionControls(type, s) {
        var html = '';
        switch (type) {
            case 'floating':
                html += cardOpen('Position') + positionGrid(s.sw_position) + cardClose();
                break;
            case 'sidetab':
                html += cardOpen('Side') +
                    '<label class="ramph-position-radio"><input type="radio" name="sw_position" value="middle-right"'+(s.sw_position!=='middle-left'?' checked':'')+'>Right side</label>' +
                    '<label class="ramph-position-radio"><input type="radio" name="sw_position" value="middle-left"'+(s.sw_position==='middle-left'?' checked':'')+'>Left side</label>' +
                    rangeRow('Vertical Nudge', 'sw_offset_y', -35, 35, s.sw_offset_y || 0, 'vh', 'ramph-range-input--nudge') +
                    cardClose();
                break;
            case 'inject':
                html += cardOpen('Inject Target') +
                    '<p class="ramph-set-hint" style="margin-bottom:12px;">Enter a CSS selector for the element the switcher will be injected into. e.g. <code>.site-header nav</code></p>' +
                    '<div class="ramph-dash-stat-row">' +
                        '<div class="ramph-set-label">Target Selector</div>' +
                        '<div class="ramph-set-control"><input type="text" name="sw_inject_selector" value="'+(s.sw_inject_selector||'')+'" class="ramph-set-select" placeholder=".site-header nav" style="width:100%;"></div>' +
                    '</div>' +
                    cardClose();
                break;
            // dropdown/inline/flags — no position tab, spacing is in Alignment tab
        }
        return html;
    }

    // ── Widget preview (JS-rendered) ──────────────────────────────────────

    function buildWidgetHTML(type, s) {
        var showFlags = s.switcher_show_flags !== '0' && s.switcher_show_flags !== false;
        var showNames = s.switcher_show_names !== '0' && s.switcher_show_names !== false;
        var nameFmt   = s.sw_name_format  || 'english';
        var flagSize  = {small:'22px',medium:'28px',large:'36px'}[s.sw_flag_size] || '28px';
        var sep       = sepChar(s.sw_separator || 'pipe');
        var bg        = s.sw_bg           || '#ffffff';
        var text      = s.sw_text         || '#333333';
        var border    = s.sw_border       || '#dddddd';
        var bw        = parseInt(s.sw_border_width) || 1;
        var activeBg  = s.sw_active_bg    || '#5184b3';
        var activeTxt = s.sw_active_text  || '#ffffff';
        var radius    = parseInt(s.sw_radius) || 6;

        var items = langs.map(function(l){ return miniLabel(l, showFlags, showNames, nameFmt); });
        var first = items[0] || 'EN';

        var html = '';

        switch (type) {
            case 'dropdown':
                var toggleLabel = miniLabel(langs[0]||{flag:'🌐',name:'Language',native:'Lang',code:'EN'}, showFlags, showNames, nameFmt);
                html = '<div style="display:inline-block;">' +
                    '<div style="background:'+bg+';border:'+bw+'px solid '+border+';border-radius:'+radius+'px;padding:6px 12px;display:inline-flex;align-items:center;gap:8px;cursor:pointer;font-size:13px;white-space:nowrap;color:'+text+';">' +
                        '<span>'+toggleLabel+'</span><span style="font-size:14px;opacity:.6;">▾</span>' +
                    '</div>' +
                    '<div style="background:'+bg+';border:'+bw+'px solid '+border+';border-radius:'+radius+'px;margin-top:4px;overflow:hidden;width:max-content;">' +
                        langs.map(function(l,i){
                            var lbg = i===0?activeBg:bg, ltxt = i===0?activeTxt:text;
                            return '<div style="padding:7px 14px;background:'+lbg+';color:'+ltxt+';font-size:12px;display:flex;align-items:center;gap:6px;white-space:nowrap;'+(i===0?'font-weight:600;':'')+'">'+
                                miniLabel(l, showFlags, showNames, nameFmt)+
                            '</div>';
                        }).join('') +
                    '</div>' +
                '</div>';
                break;

            case 'inline':
                html = '<div style="display:inline-flex;align-items:center;gap:0;font-size:13px;background:none;">';
                langs.forEach(function(l,i){
                    if (i>0) html += '<span style="padding:0 6px;opacity:.35;color:'+text+';">'+sep+'</span>';
                    var itemColor = i===0 ? activeBg : text;
                    html += '<span style="padding:4px 6px;color:'+itemColor+';'+(i===0?'font-weight:600;':'opacity:.65;')+'background:none;">'+
                        miniLabel(l,showFlags,showNames,nameFmt)+'</span>';
                });
                html += '</div>';
                break;

            case 'flags':
                html = '<div style="display:inline-flex;align-items:center;gap:8px;background:none;">';
                langs.forEach(function(l,i){
                    html += '<span style="font-size:'+flagSize+';opacity:'+(i===0?'1':'.5')+';">'+l.flag+'</span>';
                });
                html += '</div>';
                break;

            case 'floating':
                // Show closed blob button — hint shown in card header via ramph-preview-widget-hint
                html = '<div style="width:52px;height:52px;border-radius:50%;background:'+activeBg+';display:flex;align-items:center;justify-content:center;box-shadow:0 4px 14px rgba(0,0,0,.28);cursor:pointer;">' +
                    '<img src="'+blobIcon+'" style="width:26px;height:26px;filter:brightness(10);display:block;">' +
                '</div>';
                break;

            case 'sidetab':
                var stPos    = s.sw_position || 'middle-right';
                var stLeft   = stPos.indexOf('left') >= 0;
                var stBr     = stLeft ? '0 '+radius+'px '+radius+'px 0' : radius+'px 0 0 '+radius+'px';
                var stBorder = stLeft ? 'border-left:none;' : 'border-right:none;';
                html = '<div style="display:inline-flex;flex-direction:column;gap:0;background:'+bg+';border:'+bw+'px solid '+border+';'+stBorder+'border-radius:'+stBr+';overflow:hidden;box-shadow:2px 4px 12px rgba(0,0,0,.18);">' +
                    langs.map(function(l,i){
                        var lbg=i===0?activeBg:bg, ltxt=i===0?activeTxt:text;
                        return '<div style="padding:8px 12px;background:'+lbg+';color:'+ltxt+';font-size:12px;display:flex;align-items:center;gap:6px;white-space:nowrap;'+(i===0?'font-weight:600;':'')+(i>0?'border-top:1px solid '+border+';':'')+'">' +
                            miniLabel(l,showFlags,showNames,nameFmt)+'</div>';
                    }).join('') +
                '</div>';
                break;

            case 'menu':
                html = '<div style="background:#e8eaed;padding:6px 14px;display:inline-flex;align-items:center;gap:6px;font-size:12px;border-radius:4px;">' +
                    '<span style="opacity:.5;font-size:11px;">Nav Menu</span>' +
                    '<span style="opacity:.3;">|</span>' +
                    '<span style="color:'+text+';">'+
                        miniLabel(langs[0]||{flag:'🌐',name:'Language',native:'Language',code:'EN'},showFlags,showNames,nameFmt)+
                    '</span>' +
                '</div>';
                break;

            case 'inject':
                var injectLabel = miniLabel(langs[0]||{flag:'🌐',name:'Language',native:'Lang',code:'EN'},showFlags,showNames,nameFmt);
                html = '<div style="background:#e8eaed;border-radius:6px;overflow:hidden;font-size:12px;width:100%;max-width:340px;">' +
                    '<div style="background:#c8cdd4;padding:3px 10px;font-size:10px;color:#555;letter-spacing:.04em;">TARGET ELEMENT</div>' +
                    '<div style="padding:8px 12px;display:flex;align-items:center;justify-content:space-between;gap:8px;">' +
                        '<span style="opacity:.35;font-size:11px;">Site content…</span>' +
                        '<span style="display:inline-flex;align-items:center;gap:4px;background:'+bg+';border:'+bw+'px solid '+border+';border-radius:'+radius+'px;padding:4px 10px;color:'+text+';">' +
                            '<span style="font-size:9px;opacity:.5;margin-right:2px;">injected</span>' +
                            injectLabel +
                        '</span>' +
                    '</div>' +
                '</div>';
                break;
        }
        return html;
    }

    // ── Wireframe update ──────────────────────────────────────────────────

    function pillHTML(label, large) {
        var sz = large ? '24px' : '13px';
        return '<span style="font-size:'+sz+';background:transparent;color:#444;padding:2px 4px;white-space:nowrap;">'+label+'</span>';
    }

    function buildWireframeLabel(s) {
        var showFlags = s.switcher_show_flags !== '0' && s.switcher_show_flags !== false;
        var showNames = s.switcher_show_names !== '0' && s.switcher_show_names !== false;
        var nameFmt   = s.sw_name_format || 'english';
        var sep       = sepChar(s.sw_separator || 'pipe');
        var type      = currentType;
        if (type === 'flags') return langs.map(function(l){ return l.flag||l.code; }).join('  ');
        if (type === 'inline') return langs.map(function(l){ return miniLabel(l,showFlags,showNames,nameFmt); }).join(' '+sep+' ');
        return miniLabel(langs[0]||{flag:'🌐',name:'Language',native:'Lang',code:'EN'},showFlags,showNames,nameFmt) + ' ▾';
    }

    function updateLocationToggle(type) {
        var toggle = document.getElementById('ramph-wf-location-toggle');
        if (!toggle) return;
        var show = TYPES_WITH_LOCATION.indexOf(type) >= 0;
        toggle.style.display = show ? 'flex' : 'none';
        if (!show) currentLocation = 'header'; // reset
    }

    function updateWireframe(s) {
        var navSlotEl    = document.getElementById('ramph-wf-nav-slot');
        var inlineSlotEl = document.getElementById('ramph-wf-inline-slot');
        var footerSlotEl = document.getElementById('ramph-wf-footer-slot');
        var blobEl       = document.getElementById('ramph-wf-blob');

        // Spacers for header
        var spacerBefore = document.getElementById('ramph-wf-spacer-before');
        var spacerMid    = document.getElementById('ramph-wf-spacer-mid');
        var spacerAfter  = document.getElementById('ramph-wf-spacer-after');
        // Spacers for footer
        var ftrBefore    = document.getElementById('ramph-wf-ftr-spacer-before');
        var ftrMid       = document.getElementById('ramph-wf-ftr-spacer-mid');
        var ftrAfter     = document.getElementById('ramph-wf-ftr-spacer-after');

        var label      = buildWireframeLabel(s);
        var wfFlagSize = {small:'16px',medium:'20px',large:'26px'}[s.sw_flag_size] || '20px';
        var wfHTML     = (currentType === 'flags')
            ? '<span style="font-size:'+wfFlagSize+';line-height:1;letter-spacing:3px;">' + langs.map(function(l){ return l.flag||l.code; }).join('') + '</span>'
            : pillHTML(label);

        var align = s.sw_align || 'right';

        // Spacer layout per alignment:
        //   right  → [logo][nav][spacer-mid:flex1][slot]
        //   center → [logo][nav][spacer-mid:flex1][slot][spacer-after:flex1]
        //   left   → [logo][nav][slot][spacer-after:flex1]
        function applySpacers(mid, after) {
            // Use currentSide (left/right) to position slot in wireframe
            var isRight = (currentSide === 'right');
            if (mid)   mid.style.display   = isRight ? '' : 'none';
            if (after) after.style.display  = isRight ? 'none' : '';
            if (spacerBefore) spacerBefore.style.display = 'none';
            if (ftrBefore)    ftrBefore.style.display    = 'none';
        }

        // Clear all slots and reset spacers to default (right)
        [navSlotEl, inlineSlotEl, footerSlotEl].forEach(function(el) {
            if (el) { el.innerHTML = ''; el.style.display = 'none'; el.classList.remove('ramph-wf-slot-active'); }
        });
        // Reset all spacers to right-aligned default
        if (spacerMid)   spacerMid.style.display   = '';
        if (spacerAfter) spacerAfter.style.display  = 'none';
        if (ftrMid)      ftrMid.style.display       = '';
        if (ftrAfter)    ftrAfter.style.display     = 'none';
        if (blobEl)      blobEl.style.display       = 'none';

        switch (currentType) {
            case 'floating':
            case 'sidetab':
                if (blobEl) { blobEl.style.display = 'flex'; updateBlobPos(blobEl, s); }
                break;

            case 'dropdown':
            case 'flags':
            case 'inline':
                if (currentLocation === 'footer') {
                    applySpacers(ftrMid, ftrAfter);
                    footerSlotEl.innerHTML = wfHTML;
                    footerSlotEl.style.display = 'flex';
                    footerSlotEl.style.alignItems = 'center';
                    footerSlotEl.classList.add('ramph-wf-slot-active');
                } else {
                    applySpacers(spacerMid, spacerAfter);
                    navSlotEl.innerHTML = wfHTML;
                    navSlotEl.style.display = 'flex';
                    navSlotEl.style.alignItems = 'center';
                    navSlotEl.classList.add('ramph-wf-slot-active');
                }
                break;

            case 'inject':
                // Always stays inside the nav/footer bar at the far right
                var injectHTML = '<span style="font-size:9px;background:#e8eaed;border:1px dashed #aab0bb;border-radius:3px;padding:2px 5px;color:#666;">injected →</span>' + wfHTML;
                if (currentLocation === 'footer') {
                    footerSlotEl.innerHTML = injectHTML;
                    footerSlotEl.style.display = 'flex';
                    footerSlotEl.style.alignItems = 'center';
                    footerSlotEl.style.gap = '4px';
                    footerSlotEl.classList.add('ramph-wf-slot-active');
                } else {
                    navSlotEl.innerHTML = injectHTML;
                    navSlotEl.style.display = 'flex';
                    navSlotEl.style.alignItems = 'center';
                    navSlotEl.style.gap = '4px';
                    navSlotEl.classList.add('ramph-wf-slot-active');
                }
                break;
        }

        // Sync blob colour to active bg picker
        if (blobEl) blobEl.style.background = s.sw_active_bg || '#5184b3';
    }

    function updateBlobPos(el, s) {
        var pos  = s.sw_position || 'bottom-right';
        var ox   = (parseInt(s.sw_offset_x, 10) || 10) + 'px';
        var oyRaw = parseInt(s.sw_offset_y, 10) || 0;

        // Reset
        el.style.top = 'auto'; el.style.bottom = 'auto';
        el.style.left = 'auto'; el.style.right = 'auto';
        el.style.transform = '';
        el.style.width  = '32px';
        el.style.height = '32px';
        el.style.borderRadius = (parseInt(s.sw_radius, 10) || 0) + 'px';

        if (currentType === 'sidetab') {
            // Docked to edge — nudge maps -35→15% … 0→50% … +35→85% of container
            var onLeft  = pos.indexOf('left') >= 0;
            var clamped = Math.max(-35, Math.min(35, oyRaw));
            var topPct  = 50 + clamped;   // -35→15, 0→50, +35→85
            el.style.width        = '14px';
            el.style.height       = '56px';
            el.style.borderRadius = onLeft ? '0 6px 6px 0' : '6px 0 0 6px';
            el.style.top          = topPct + '%';
            el.style.transform    = 'translateY(-50%)';
            el.style.left         = onLeft ? '0'    : 'auto';
            el.style.right        = onLeft ? 'auto' : '0';
        } else {
            var oy = (Math.max(0, oyRaw)) + 'px';
            // Floating blob — positioned by corner with offsets
            switch (pos) {
                case 'bottom-right': el.style.bottom = oy; el.style.right = ox; break;
                case 'bottom-left':  el.style.bottom = oy; el.style.left  = ox; break;
                case 'top-right':    el.style.top    = oy; el.style.right = ox; break;
                case 'top-left':     el.style.top    = oy; el.style.left  = ox; break;
                case 'middle-right': el.style.top = '50%'; el.style.right = ox; el.style.transform = 'translateY(-50%)'; break;
                case 'middle-left':  el.style.top = '50%'; el.style.left  = ox; el.style.transform = 'translateY(-50%)'; break;
                default:             el.style.bottom = oy; el.style.right = ox; break;
            }
        }
    }

    // ── Update all previews ───────────────────────────────────────────────

    function updatePreviews() {
        var s = collectSettings();

        // Widget preview — module owns the DOM if callbacks registered.
        // Non-module types are re-rendered here on every settings change.
        if (!window.ramphPreview || !window.ramphPreview._callbacks.length) {
            var _mods = (typeof moduleExists !== 'undefined') ? moduleExists : [];
            if (_mods.indexOf(currentType) < 0) {
                var widgetEl = document.getElementById('ramph-preview-widget');
                if (widgetEl) widgetEl.innerHTML = buildWidgetHTML(currentType, s);
            }
        }

        // Wireframe (also syncs blob colour)
        updateWireframe(s);

        // Alignment preview — update inner container spacing + widget live
        var apInner = document.getElementById('ramph-align-preview-inner');
        if (apInner) {
            var justifyMap = { left: 'flex-start', center: 'center', right: 'flex-end' };
            apInner.style.marginTop    = (parseInt(s.sw_margin_top    || 0)) + 'px';
            apInner.style.marginBottom = (parseInt(s.sw_margin_bottom || 0)) + 'px';
            apInner.style.padding      = (parseInt(s.sw_padding       || 4)) + 'px 12px';
            apInner.style.justifyContent = justifyMap[s.sw_align || 'right'] || 'flex-end';
            apInner.innerHTML = buildWidgetHTML(currentType, s);
        }
    }

    // ── Render controls into panel ────────────────────────────────────────

    function renderControls(type) {
        var s = collectSettings(); // start from saved defaults
        // Use saved values if same type, otherwise use defaults
        var useSaved = (saved.switcher_style && type === saved.switcher_style);
        var vals = useSaved ? Object.assign({}, saved) : {
            switcher_show_flags: true,
            switcher_show_names: true,
            sw_name_format:  'english',
            sw_flag_size:    'medium',
            sw_separator:    'pipe',
            sw_bg:           '#ffffff',
            sw_text:         '#333333',
            sw_border:       '#dddddd',
            sw_border_width: 1,
            sw_active_bg:    '#5184b3',
            sw_active_text:  '#ffffff',
            sw_radius:       6,
            sw_position:     'bottom-right',
            sw_offset_x:     20,
            sw_offset_y:     0,
            sw_margin_top:   0,
            sw_margin_bottom:0,
            sw_padding:      4,
            sw_gap:          6,
            sw_align:        'right',
            sw_menu_gap:     4,
            sw_tab_width:    32,
            sw_tab_icon_size:14,
            sw_flags_mode:   'row',
        };

        // Convert booleans to string '1'/'0' for gv() consistency
        vals.switcher_show_flags = (vals.switcher_show_flags === '1' || vals.switcher_show_flags === true || vals.switcher_show_flags === 1);
        vals.switcher_show_names = (vals.switcher_show_names === '1' || vals.switcher_show_names === true || vals.switcher_show_names === 1);

        var styleCtrl     = document.getElementById('ramph-style-controls');
        var alignCtrl     = document.getElementById('ramph-alignment-controls');
        var posCtrl       = document.getElementById('ramph-position-controls');
        if (styleCtrl) styleCtrl.innerHTML = buildStyleControls(type, vals);
        if (alignCtrl) alignCtrl.innerHTML = buildAlignmentControls(type, vals);
        if (posCtrl)   posCtrl.innerHTML   = buildPositionControls(type, vals);

        // Wire up live-update listeners
        attachListeners();
        updatePreviews();
    }

    // ── Attach change listeners after DOM injection ───────────────────────

    function attachListeners() {
        document.querySelectorAll(
            '#ramph-style-controls input, #ramph-style-controls select,' +
            '#ramph-alignment-controls input, #ramph-alignment-controls select,' +
            '#ramph-position-controls input, #ramph-position-controls select'
        ).forEach(function(el) {
            el.addEventListener('input',  onControlChange);
            el.addEventListener('change', onControlChange);
        });
    }

    function onControlChange(e) {
        isDirty = true;
        // Update range value labels
        if (this.type === 'range') {
            var unit = this.name === 'sw_offset_y' ? 'vh' : 'px';
            document.querySelectorAll('.ramph-range-val[data-for="'+this.name+'"]').forEach(function(lbl) {
                lbl.textContent = e.target.value + unit;
            });
        }
        // Flags mode toggle — grey/ungrey the conditional gap rows
        if (this.name === 'sw_flags_mode') {
            var isExpand = this.value === 'expand';
            document.querySelectorAll('.ramph-flags-row-gap').forEach(function(el) {
                el.classList.toggle('ramph-row-disabled', isExpand);
            });
            document.querySelectorAll('.ramph-flags-menu-gap').forEach(function(el) {
                el.classList.toggle('ramph-row-disabled', !isExpand);
            });
        }
        updatePreviews();
    }

    // ── Type selection ────────────────────────────────────────────────────

    function selectType(type) {
        currentType = type;
        isDirty     = false;

        // Update grid active state
        document.querySelectorAll('.ramph-sw-type-option').forEach(function(opt) {
            opt.classList.toggle('ramph-sw-type-option--active', opt.dataset.type === type);
        });

        // Hide placeholder, show panel
        var placeholder = document.getElementById('ramph-no-type');
        var panel       = document.getElementById('ramph-type-panel');
        if (placeholder) placeholder.style.display = 'none';
        if (panel)       panel.style.display       = '';

        updatePositionTabVisibility(type);
        updateLocationToggle(type);
        renderControls(type);
        switchSubTab('style');
    }

    // ── Sub-tab switching ─────────────────────────────────────────────────

    function switchSubTab(subtab) {
        currentSubTab = subtab;
        document.querySelectorAll('.ramph-subtab').forEach(function(t) {
            t.classList.toggle('ramph-subtab-active', t.dataset.subtab === subtab);
        });
        document.getElementById('ramph-subpanel-style').style.display     = subtab === 'style'     ? '' : 'none';
        document.getElementById('ramph-subpanel-alignment').style.display = subtab === 'alignment' ? '' : 'none';
        document.getElementById('ramph-subpanel-position').style.display  = subtab === 'position'  ? '' : 'none';
    }

    function updatePositionTabVisibility(type) {
        var posTab = document.getElementById('ramph-subtab-position');
        if (!posTab) return;
        var show = TYPES_WITH_POSITION.indexOf(type) >= 0;
        posTab.style.display = show ? '' : 'none';
        // If position tab was active but type no longer supports it, fall back to style
        if (!show && currentSubTab === 'position') switchSubTab('style');
    }

    document.querySelectorAll('.ramph-subtab').forEach(function(tab) {
        tab.addEventListener('click', function(e) {
            e.preventDefault();
            switchSubTab(this.dataset.subtab);
        });
    });

    // ── Location + side buttons (event delegation — dynamically injected) ──

    document.addEventListener('click', function(e) {
        // Placement card — location buttons
        if (e.target.classList.contains('ramph-loc-btn')) {
            if (e.target.disabled || e.target.classList.contains('ramph-loc-btn--disabled')) return;
            currentLocation = e.target.dataset.loc;
            document.querySelectorAll('.ramph-loc-btn').forEach(function(b) {
                var active = b.dataset.loc === currentLocation;
                b.classList.toggle('ramph-loc-btn--active', active);
                b.style.background   = active ? '#5184b3' : '#fff';
                b.style.color        = active ? '#fff'    : '#444';
                b.style.borderColor  = active ? '#5184b3' : '#ddd';
                b.style.fontWeight   = active ? '600'     : '400';
            });
            // Sync wireframe toggle buttons too
            document.querySelectorAll('.ramph-wf-location-btn').forEach(function(b) {
                b.classList.toggle('ramph-wf-location-btn--active', b.dataset.loc === currentLocation);
            });
            isDirty = true;
            updatePreviews();
        }
        // Placement card — side buttons
        if (e.target.classList.contains('ramph-side-btn')) {
            currentSide = e.target.dataset.side;
            document.querySelectorAll('.ramph-side-btn').forEach(function(b) {
                var active = b.dataset.side === currentSide;
                b.classList.toggle('ramph-side-btn--active', active);
                b.style.background   = active ? '#5184b3' : '#fff';
                b.style.color        = active ? '#fff'    : '#444';
                b.style.borderColor  = active ? '#5184b3' : '#ddd';
                b.style.fontWeight   = active ? '600'     : '400';
            });
            isDirty = true;
            updatePreviews();
        }
    });

    // ── Header/Footer wireframe toggle (syncs currentLocation) ───────────

    document.querySelectorAll('.ramph-wf-location-btn').forEach(function(btn) {
        btn.addEventListener('click', function() {
            if (this.disabled || this.classList.contains('ramph-wf-location-btn--disabled')) return;
            currentLocation = this.dataset.loc;
            document.querySelectorAll('.ramph-wf-location-btn').forEach(function(b) {
                b.classList.toggle('ramph-wf-location-btn--active', b.dataset.loc === currentLocation);
            });
            // Sync placement card buttons
            document.querySelectorAll('.ramph-loc-btn').forEach(function(b) {
                var active = b.dataset.loc === currentLocation;
                b.classList.toggle('ramph-loc-btn--active', active);
                b.style.background  = active ? '#5184b3' : '#fff';
                b.style.color       = active ? '#fff'    : '#444';
                b.style.borderColor = active ? '#5184b3' : '#ddd';
                b.style.fontWeight  = active ? '600'     : '400';
            });
            isDirty = true;
            updatePreviews();
        });
    });

    // ── Top-level tabs (Design | Custom CSS) ─────────────────────────────

    function switchTopTab(tabName) {
        var designPanel = document.getElementById('ramph-panel-design');
        var cssPanel    = document.getElementById('ramph-panel-css');
        if (designPanel) designPanel.style.display = tabName === 'design' ? '' : 'none';
        if (cssPanel)    cssPanel.style.display    = tabName === 'css'    ? '' : 'none';
        document.querySelectorAll('.ramph-tab[data-top-tab]').forEach(function(t) {
            t.classList.toggle('ramph-tab-active', t.dataset.topTab === tabName);
        });
    }

    var designTab = document.getElementById('ramph-top-tab-design');
    if (designTab) designTab.addEventListener('click', function(e) {
        e.preventDefault();
        switchTopTab('design');
    });

    // The Custom CSS tab only exists when the Pro add-on provides it.
    var cssTab = document.getElementById('ramph-top-tab-css');
    if (cssTab) cssTab.addEventListener('click', function(e) {
        e.preventDefault();
        if (isDirty) {
            showUnsavedOverlay(function(){ switchTopTab('css'); });
        } else {
            switchTopTab('css');
        }
    });

    // ── Unsaved changes overlay ───────────────────────────────────────────

    var overlayCallback = null;

    function showUnsavedOverlay(cb) {
        overlayCallback = cb;
        var ov = document.getElementById('ramph-unsaved-overlay');
        ov.style.display = 'flex';
    }

    document.getElementById('ramph-overlay-save').addEventListener('click', function() {
        document.getElementById('ramph-unsaved-overlay').style.display = 'none';
        doSave(function(ok) {
            if (ok && overlayCallback) overlayCallback();
            overlayCallback = null;
        });
    });

    document.getElementById('ramph-overlay-discard').addEventListener('click', function() {
        isDirty = false;
        document.getElementById('ramph-unsaved-overlay').style.display = 'none';
        if (overlayCallback) overlayCallback();
        overlayCallback = null;
    });

    document.getElementById('ramph-overlay-cancel').addEventListener('click', function() {
        document.getElementById('ramph-unsaved-overlay').style.display = 'none';
        overlayCallback = null;
    });

    // ── Save ──────────────────────────────────────────────────────────────

    function doSave(callback) {
        var saveBtn = document.getElementById('ramph-design-save') || document.getElementById('ramph-css-save');
        var saveMsg = document.getElementById('ramph-design-save-msg') || document.getElementById('ramph-css-save-msg');
        if (saveBtn) { saveBtn.disabled = true; saveBtn.textContent = 'Saving…'; }

        var data = collectSettings();
        data.action = 'ramph_save_design';
        data.nonce  = nonce;

        // Include custom CSS if on CSS tab
        var cssEl = document.getElementById('ramph-sw-custom-css');
        if (cssEl) data.sw_custom_css = cssEl.value;

        fetch(ajaxUrl, {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams(data),
        })
        .then(function(r){ return r.json(); })
        .then(function(res) {
            if (saveBtn) { saveBtn.disabled = false; saveBtn.textContent = 'Save'; }
            if (res.success) {
                isDirty = false;
                // Update saved reference
                saved = Object.assign(saved, data);
                if (saveMsg) {
                    saveMsg.textContent = '✓ Saved';
                    saveMsg.style.color = '#28a745';
                    setTimeout(function(){ saveMsg.textContent = ''; }, 2500);
                }
                if (callback) callback(true);
            } else {
                if (saveMsg) { saveMsg.textContent = 'Error saving.'; saveMsg.style.color = '#dc3545'; }
                if (callback) callback(false);
            }
        })
        .catch(function() {
            if (saveBtn) { saveBtn.disabled = false; }
            if (saveMsg) { saveMsg.textContent = 'Connection error.'; saveMsg.style.color = '#dc3545'; }
            if (callback) callback(false);
        });
    }

    var saveBtn = document.getElementById('ramph-design-save');
    if (saveBtn) saveBtn.addEventListener('click', function(){ doSave(); });

    var cssSaveBtn = document.getElementById('ramph-css-save');
    if (cssSaveBtn) cssSaveBtn.addEventListener('click', function(){ doSave(); });

    // CodeMirror CSS editor is initialised in a deferred script below,
    // after footer scripts (wp-codemirror + css mode) have loaded.

    // ── Type grid click ───────────────────────────────────────────────────

    document.querySelectorAll('.ramph-sw-type-option input[type="radio"]').forEach(function(radio) {
        radio.addEventListener('change', function() {
            if (!this.disabled) selectType(this.value);
        });
    });

    // ── Init ──────────────────────────────────────────────────────────────

    // If a type is saved, open the panel with saved values.
    // If nothing saved, show placeholder and leave grid unselected.
    if (saved.switcher_style) {
        selectType(saved.switcher_style);
    }

    // ── ramphPreview bridge (used by preview-{type}.js modules) ────────────

    var ramphPreview = {
        langs:      langs,
        settings:   saved,
        miniLabel:  miniLabel,
        blobIcon:   blobIcon,
        _callbacks: [],
        /** Register a callback to be called on every updatePreviews(). */
        onUpdate: function(fn) { ramphPreview._callbacks.push(fn); },
        /** Called internally by updatePreviews() below. */
        _fire: function() {
            ramphPreview.settings = collectSettings();
            ramphPreview._callbacks.forEach(function(fn){ try{ fn(); }catch(e){} });
        },
    };
    window.ramphPreview = ramphPreview;

    // Patch updatePreviews to also fire module callbacks
    var _origUpdate = updatePreviews;
    updatePreviews = function() { _origUpdate(); ramphPreview._fire(); };

    // ── Dynamic preview JS loader ─────────────────────────────────────────

    var _loadedPreviewType = null;
    // Map of type → preview script URL (covers both free modules/ and pro/modules/)
    var moduleUrls = ramphDesign.moduleUrls;
    var moduleExists = Object.keys(moduleUrls);

    function loadPreviewModule(type) {
        _loadedPreviewType = type;

        // Always remove old module script and reset callbacks
        var old = document.getElementById('ramph-preview-module-script');
        if (old) old.parentNode.removeChild(old);
        ramphPreview._callbacks = [];

        // Always wipe the widget container so stale module DOM never bleeds through
        var widgetEl = document.getElementById('ramph-preview-widget');
        if (widgetEl) widgetEl.innerHTML = '';

        var hint = document.getElementById('ramph-preview-widget-hint');

        if (moduleUrls[type]) {
            // Module file exists — load it, it will render and set its own hint
            if (hint) hint.textContent = '';
            var src = moduleUrls[type];
            var s   = document.createElement('script');
            s.id    = 'ramph-preview-module-script';
            s.src   = src + '?v=' + ramphDesign.version;
            s.async = false;
            document.body.appendChild(s);
        } else {
            // No module — render immediately via buildWidgetHTML
            var s2 = collectSettings();
            if (widgetEl) widgetEl.innerHTML = buildWidgetHTML(type, s2);
            if (hint) {
                var interactiveTypes = ['floating'];
                hint.textContent = interactiveTypes.indexOf(type) >= 0 ? '| click to open' : '';
            }
        }
    }

    // Wrap selectType to trigger module load
    var _origSelectType = selectType;
    selectType = function(type) {
        _origSelectType(type);
        loadPreviewModule(type);
    };

    // Load module for already-saved type
    if (saved.switcher_style) {
        loadPreviewModule(saved.switcher_style);
    }

})();

// Runs after footer scripts — wp.codeEditor + CSS mode are available here
window.addEventListener('load', function() {
    var cssTextarea  = document.getElementById('ramph-sw-custom-css');
    var cssPreviewEl = document.getElementById('ramph-custom-css-preview');
    if (!cssTextarea) return;

    // WP enqueues CodeMirror via wp.codeEditor.initialize() — preferred path.
    // Falls back to global CodeMirror if directly available.
    var editorInstance = null;
    if (typeof wp !== 'undefined' && wp.codeEditor && wp.codeEditor.initialize) {
        var settings = wp.codeEditor.defaultSettings || {};
        // Override theme to Material Darker (we enqueue our own theme CSS).
        settings = jQuery.extend(true, {}, settings);
        settings.codemirror = jQuery.extend({}, settings.codemirror || {}, {
            mode:           'text/css',
            theme:          'material-darker',
            lineNumbers:    true,
            lineWrapping:   false,
            indentUnit:     4,
            tabSize:        4,
            indentWithTabs: false,
            autofocus:      false,
        });
        var ed = wp.codeEditor.initialize(cssTextarea, settings);
        if (ed && ed.codemirror) {
            editorInstance = ed.codemirror;
        }
    } else if (typeof CodeMirror !== 'undefined') {
        editorInstance = CodeMirror.fromTextArea(cssTextarea, {
            mode:           'text/css',
            theme:          'material-darker',
            lineNumbers:    true,
            lineWrapping:   false,
            indentUnit:     4,
            tabSize:        4,
            indentWithTabs: false,
            autofocus:      false,
            extraKeys:      { Tab: function(cm){ cm.replaceSelection('    '); } },
        });
    }

    if (editorInstance) {
        if (cssPreviewEl) cssPreviewEl.textContent = cssTextarea.value;
        editorInstance.on('change', function(cm) {
            cm.save();
            if (cssPreviewEl) cssPreviewEl.textContent = cm.getValue();
        });
        document.querySelectorAll('[data-top-tab]').forEach(function(tab) {
            tab.addEventListener('click', function() {
                if (this.dataset.topTab === 'css') {
                    setTimeout(function(){ editorInstance.refresh(); }, 10);
                }
            });
        });
    } else {
        // Fallback plain textarea
        if (cssPreviewEl) cssPreviewEl.textContent = cssTextarea.value;
        cssTextarea.addEventListener('input', function() {
            if (cssPreviewEl) cssPreviewEl.textContent = this.value;
        });
    }
});
