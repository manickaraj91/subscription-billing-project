export default function FieldError({ errors, name }) {
  const message = errors?.[name]?.[0];
  return message ? <div className="field-error">{message}</div> : null;
}