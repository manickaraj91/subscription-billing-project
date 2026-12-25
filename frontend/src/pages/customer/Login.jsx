import LoginPage from '../shared/LoginPage.jsx';

/** Customer portal sign-in. Uses the shared login form with the customer role. */
export default function CustomerLogin() {
  return <LoginPage role="customer" />;
}