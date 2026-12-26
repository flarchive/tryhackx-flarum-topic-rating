import Component from 'flarum/common/Component';
import PillPicker, { groupPills } from './PillPicker';
import { parseIds } from '../utils/tags';

export default class GroupsField extends Component {
  view() {
    const { stream, label, help } = this.attrs;

    return (
      <div className="Form-group">
        <label>{label}</label>
        <div className="helpText">{help}</div>
        <PillPicker items={groupPills()} selected={parseIds(stream(), ['1'])} onchange={(ids) => stream(JSON.stringify(ids))} toolbar={true} />
      </div>
    );
  }
}
