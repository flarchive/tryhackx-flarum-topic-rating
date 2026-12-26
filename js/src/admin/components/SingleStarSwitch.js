import Component from 'flarum/common/Component';
import Switch from 'flarum/common/components/Switch';

const on = (value) => !!value && value !== '0';

/**
 * A switch that is only shown when the list uses a single star.
 */
export default class SingleStarSwitch extends Component {
  view() {
    const { stream, getSetting, label, help, requires } = this.attrs;
    const single = ['desktop', 'mobile'].some((device) => String(getSetting('tryhackx-topic-rating.list_style_' + device)()).startsWith('single_'));

    if (!single || (requires && !on(getSetting(requires)()))) return null;

    return (
      <div className="Form-group">
        <Switch state={on(stream())} onchange={stream}>
          {label}
        </Switch>
        <div className="helpText">{help}</div>
      </div>
    );
  }
}
